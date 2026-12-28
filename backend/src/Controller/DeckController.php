<?php

declare(strict_types=1);

namespace App\Controller;

use App\Deck\DeckService;
use App\Dto\DeckCardInput;
use App\Dto\DeckInput;
use App\Dto\DeckListInput;
use App\Entity\Card;
use App\Entity\CardPrint;
use App\Entity\Deck;
use App\Entity\User;
use App\Repository\DeckRepository;
use App\Security\DeckVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

#[Route('/api/decks')]
final class DeckController extends AbstractController
{
    public function __construct(
        private readonly DeckService $service,
        private readonly DeckRepository $decks,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('', name: 'deck_list', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json(['items' => $this->service->list($user->getId())]);
    }

    #[Route('/shared', name: 'deck_shared', methods: ['GET'])]
    public function shared(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json(['items' => $this->service->list($user->getId(), sharedByOthers: true)]);
    }

    #[Route('', name: 'deck_create', methods: ['POST'])]
    public function create(#[CurrentUser] User $user, #[MapRequestPayload] DeckInput $input): JsonResponse
    {
        if (null !== $error = $this->checkQuota($user)) {
            return $error;
        }
        $deck = new Deck($user, trim($input->name), $input->format, $input->description, $input->shared);
        $this->em->persist($deck);
        $this->em->flush();

        return $this->json(['id' => (string) $deck->getId()], Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'deck_show', requirements: ['id' => Requirement::UUID_V7], methods: ['GET'])]
    #[IsGranted(DeckVoter::VIEW, subject: 'deck')]
    public function show(Deck $deck, #[CurrentUser] User $user): JsonResponse
    {
        return $this->json($this->service->view($deck, $user));
    }

    #[Route('/{id}', name: 'deck_update', requirements: ['id' => Requirement::UUID_V7], methods: ['PUT'])]
    #[IsGranted(DeckVoter::EDIT, subject: 'deck')]
    public function update(Deck $deck, #[CurrentUser] User $user, #[MapRequestPayload] DeckInput $input): JsonResponse
    {
        $deck->update(trim($input->name), $input->format, $input->description, $input->shared);
        $this->em->flush();

        return $this->json($this->service->view($deck, $user));
    }

    #[Route('/{id}', name: 'deck_delete', requirements: ['id' => Requirement::UUID_V7], methods: ['DELETE'])]
    #[IsGranted(DeckVoter::EDIT, subject: 'deck')]
    public function delete(Deck $deck): Response
    {
        $this->em->remove($deck);
        $this->em->flush();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/{id}/cards', name: 'deck_card', requirements: ['id' => Requirement::UUID_V7], methods: ['PUT'])]
    #[IsGranted(DeckVoter::EDIT, subject: 'deck')]
    public function setCard(Deck $deck, #[CurrentUser] User $user, #[MapRequestPayload] DeckCardInput $input): JsonResponse
    {
        $card = $this->em->find(Card::class, Uuid::fromString($input->cardId));
        $print = null === $input->printId ? null : $this->em->find(CardPrint::class, Uuid::fromString($input->printId));
        if (null === $card || null !== $input->printId && (null === $print || !$print->getCard()->getId()->equals($card->getId()))) {
            return $this->json(['error' => 'Carte ou impression inconnue.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($input->quantity > 0 && null === $deck->findCard($card, $input->board) && \count($deck->getCards()) >= DeckService::MAX_ENTRIES) {
            return $this->json(['error' => 'Ce deck contient trop de cartes différentes.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $deck->setCard($card, $input->board, $input->quantity, $print);
        $this->em->flush();

        return $this->json($this->service->view($deck, $user));
    }

    #[Route('/{id}/import', name: 'deck_import', requirements: ['id' => Requirement::UUID_V7], methods: ['POST'])]
    #[IsGranted(DeckVoter::EDIT, subject: 'deck')]
    public function import(Deck $deck, #[MapRequestPayload] DeckListInput $input): JsonResponse
    {
        return $this->json($this->service->importList($deck, $input->text, $input->replace));
    }

    #[Route('/{id}/export', name: 'deck_export', requirements: ['id' => Requirement::UUID_V7], methods: ['GET'])]
    #[IsGranted(DeckVoter::VIEW, subject: 'deck')]
    public function export(Deck $deck): JsonResponse
    {
        return $this->json(['text' => $this->service->exportList($deck)]);
    }

    /** Copie un deck lisible (le sien ou un deck partagé) dans ses propres decks. */
    #[Route('/{id}/duplicate', name: 'deck_duplicate', requirements: ['id' => Requirement::UUID_V7], methods: ['POST'])]
    #[IsGranted(DeckVoter::VIEW, subject: 'deck')]
    public function duplicate(Deck $deck, #[CurrentUser] User $user): JsonResponse
    {
        return $this->checkQuota($user) ?? $this->json(['id' => (string) $this->service->duplicate($deck, $user)->getId()], Response::HTTP_CREATED);
    }

    private function checkQuota(User $user): ?JsonResponse
    {
        return $this->decks->countForOwner($user->getId()) >= DeckService::MAX_DECKS
            ? $this->json(['error' => 'Nombre maximal de decks atteint.'], Response::HTTP_UNPROCESSABLE_ENTITY)
            : null;
    }
}
