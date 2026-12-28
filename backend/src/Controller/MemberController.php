<?php

declare(strict_types=1);

namespace App\Controller;

use App\Collection\CollectionReader;
use App\Dto\CollectionQuery;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Security\MemberVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Ce que les membres partagent entre eux, en lecture seule. */
#[Route('/api/members')]
final class MemberController extends AbstractController
{
    #[Route('', name: 'member_list', methods: ['GET'])]
    public function list(#[CurrentUser] User $user, UserRepository $users): JsonResponse
    {
        $members = array_filter($users->findBy(['collectionShared' => true], ['displayName' => 'ASC']), static fn (User $m): bool => !$m->getId()->equals($user->getId()));

        return $this->json(['items' => array_values(array_map(static fn (User $m): array => ['id' => (string) $m->getId(), 'displayName' => $m->getDisplayName()], $members))]);
    }

    #[Route('/{id}/collection', name: 'member_collection', requirements: ['id' => Requirement::UUID_V7], methods: ['GET'])]
    #[IsGranted(MemberVoter::VIEW_COLLECTION, subject: 'member')]
    public function collection(User $member, CollectionReader $reader, #[MapQueryString(validationFailedStatusCode: 422)] CollectionQuery $query = new CollectionQuery()): JsonResponse
    {
        return $this->json(['member' => $member->getDisplayName(), ...$reader->page($member->getId(), $query, showLocations: false)]);
    }
}
