<?php

declare(strict_types=1);

namespace App\Controller;

use App\Collection\CollectionImporter;
use App\Collection\CollectionReader;
use App\Collection\CollectionStore;
use App\Collection\CsvFormat;
use App\Dto\CollectionItemInput;
use App\Dto\CollectionQuery;
use App\Dto\LocationInput;
use App\Entity\CardPrint;
use App\Entity\CollectionItem;
use App\Entity\StorageLocation;
use App\Entity\User;
use App\Security\CollectionItemVoter;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[Route('/api/collection')]
final class CollectionController extends AbstractController
{
    public function __construct(
        private readonly CollectionReader $reader,
        private readonly CollectionStore $store,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('', name: 'collection_list', methods: ['GET'])]
    public function list(#[CurrentUser] User $user, #[MapQueryString(validationFailedStatusCode: 422)] CollectionQuery $query = new CollectionQuery()): JsonResponse
    {
        return $this->json($this->reader->page($user->getId(), $query));
    }

    #[Route('/stats', name: 'collection_stats', methods: ['GET'])]
    public function stats(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json($this->reader->stats($user->getId()));
    }

    #[Route('', name: 'collection_add', methods: ['POST'])]
    public function add(#[CurrentUser] User $user, #[MapRequestPayload] CollectionItemInput $input): Response
    {
        if (null !== $error = $this->check($user, $input)) {
            return $error;
        }
        $this->store->add($user->getId(), [$input->toLot()]);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/{id}', name: 'collection_update', requirements: ['id' => Requirement::UUID_V7], methods: ['PUT'])]
    #[IsGranted(CollectionItemVoter::EDIT, subject: 'item')]
    public function update(CollectionItem $item, #[CurrentUser] User $user, #[MapRequestPayload] CollectionItemInput $input): Response
    {
        if (null !== $error = $this->check($user, $input)) {
            return $error;
        }
        $this->store->replace($item, $input->toLot());

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/{id}', name: 'collection_delete', requirements: ['id' => Requirement::UUID_V7], methods: ['DELETE'])]
    #[IsGranted(CollectionItemVoter::EDIT, subject: 'item')]
    public function delete(CollectionItem $item): Response
    {
        $this->em->remove($item);
        $this->em->flush();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/export', name: 'collection_export', methods: ['GET'])]
    public function export(#[CurrentUser] User $user): StreamedResponse
    {
        $response = new StreamedResponse(function () use ($user): void {
            $out = fopen('php://output', 'w');
            \assert(false !== $out);
            fputcsv($out, CsvFormat::HEADER, ',', '"', '');
            foreach ($this->reader->export($user->getId()) as $r) {
                fputcsv($out, [
                    (string) $r->int('quantity'), CsvFormat::escape($r->str('name')), $r->str('set_code'), CsvFormat::escape($r->str('set_name')), $r->str('collector_number'),
                    'nonfoil' === $r->str('finish') ? 'normal' : $r->str('finish'), $r->str('lang'), $r->str('condition'), $r->str('rarity'),
                    CsvFormat::escape($r->str('location_name')), $r->str('unit_price'), $r->str('print_id'),
                ], ',', '"', '');
            }
        });
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="grimoire-collection.csv"');

        return $response;
    }

    /** Le fichier est lu en mémoire puis oublié : rien n'est stocké sur le serveur. */
    #[Route('/import', name: 'collection_import', methods: ['POST'])]
    public function import(
        #[CurrentUser] User $user,
        CollectionImporter $importer,
        #[MapUploadedFile([new Assert\NotNull(), new Assert\File(maxSize: '5M', mimeTypes: ['text/plain', 'text/csv', 'application/csv'])])] ?UploadedFile $file = null,
    ): JsonResponse {
        \assert(null !== $file);
        try {
            return $this->json($importer->import($user, $file->getContent()));
        } catch (\InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/locations', name: 'location_list', methods: ['GET'])]
    public function locations(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json(['items' => $this->reader->locations($user->getId())]);
    }

    #[Route('/locations', name: 'location_create', methods: ['POST'])]
    public function createLocation(#[CurrentUser] User $user, #[MapRequestPayload] LocationInput $input): JsonResponse
    {
        $location = new StorageLocation($user, trim($input->name), $input->kind);
        $this->em->persist($location);

        return $this->saveLocation($location, Response::HTTP_CREATED);
    }

    #[Route('/locations/{id}', name: 'location_update', requirements: ['id' => Requirement::UUID_V7], methods: ['PUT'])]
    #[IsGranted(CollectionItemVoter::EDIT, subject: 'location')]
    public function updateLocation(StorageLocation $location, #[MapRequestPayload] LocationInput $input): JsonResponse
    {
        $location->update(trim($input->name), $input->kind);

        return $this->saveLocation($location, Response::HTTP_OK);
    }

    #[Route('/locations/{id}', name: 'location_delete', requirements: ['id' => Requirement::UUID_V7], methods: ['DELETE'])]
    #[IsGranted(CollectionItemVoter::EDIT, subject: 'location')]
    public function deleteLocation(StorageLocation $location): Response
    {
        $this->store->removeLocation($location->getOwner()->getId(), $location->getId());

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function saveLocation(StorageLocation $location, int $status): JsonResponse
    {
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            return $this->json(['error' => 'Un rangement porte déjà ce nom.'], Response::HTTP_CONFLICT);
        }

        return $this->json(['id' => (string) $location->getId(), 'name' => $location->getName(), 'kind' => $location->getKind()->value, 'cards' => 0], $status);
    }

    /** L'impression doit exister et le rangement appartenir à l'utilisateur. */
    private function check(User $user, CollectionItemInput $input): ?JsonResponse
    {
        if (null === $this->em->find(CardPrint::class, Uuid::fromString($input->printId))) {
            return $this->json(['error' => 'Impression inconnue.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (null !== $input->locationId
            && null === $this->em->getRepository(StorageLocation::class)->findOneBy(['id' => $input->locationId, 'owner' => $user])) {
            return $this->json(['error' => 'Rangement inconnu.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return null;
    }
}
