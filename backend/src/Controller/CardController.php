<?php

declare(strict_types=1);

namespace App\Controller;

use App\Catalog\CardFinder;
use App\Dto\CardSearchQuery;
use App\Dto\ScanInput;
use App\Entity\User;
use App\Scan\ScanMatcher;
use App\Support\Row;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;

/** Catalogue : mêmes données pour tous les membres, seul « owned » dépend de l'utilisateur. */
#[Route('/api')]
final class CardController extends AbstractController
{
    public function __construct(private readonly CardFinder $finder)
    {
    }

    #[Route('/cards', name: 'card_search', methods: ['GET'])]
    public function search(#[CurrentUser] User $user, #[MapQueryString(validationFailedStatusCode: 422)] CardSearchQuery $query = new CardSearchQuery()): JsonResponse
    {
        return $this->json($this->finder->search($query, $user->getId()));
    }

    #[Route('/cards/{id}', name: 'card_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function show(Uuid $id, #[CurrentUser] User $user): JsonResponse
    {
        return $this->json($this->finder->detail($id, $user->getId()) ?? throw $this->createNotFoundException());
    }

    #[Route('/sets', name: 'set_list', methods: ['GET'])]
    public function sets(): JsonResponse
    {
        return $this->json(['items' => $this->finder->sets()]);
    }

    #[Route('/prints/{id}/history', name: 'print_history', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function history(Uuid $id, Connection $db): JsonResponse
    {
        $rows = $db->fetchAllAssociative('SELECT day, eur, eur_foil FROM price_point WHERE print_id = ? ORDER BY day DESC LIMIT 365', [(string) $id]);

        return $this->json(['items' => array_map(
            static fn (Row $r): array => ['day' => $r->str('day'), 'eur' => $r->floatOrNull('eur'), 'eurFoil' => $r->floatOrNull('eur_foil')],
            Row::all(array_reverse($rows)),
        )]);
    }

    #[Route('/catalog/status', name: 'catalog_status', methods: ['GET'])]
    public function status(Connection $db): JsonResponse
    {
        $row = new Row($db->fetchAssociative(
            "SELECT (SELECT version FROM catalog_sync WHERE source = 'default_cards') AS version, (SELECT COUNT(*) FROM card_print) AS prints, (SELECT COUNT(*) FROM card_fingerprint) AS fingerprints",
        ) ?: []);

        return $this->json(['updatedAt' => $row->strOrNull('version'), 'prints' => $row->int('prints'), 'scannable' => $row->int('fingerprints')]);
    }

    #[Route('/scan/match', name: 'scan_match', methods: ['POST'])]
    public function scan(#[CurrentUser] User $user, #[MapRequestPayload] ScanInput $input, ScanMatcher $matcher): JsonResponse
    {
        \assert([] !== $input->hashes); // garanti par la validation

        return $this->json(['items' => $matcher->match($input->hashes, $user->getId())]);
    }
}
