<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\CollectionItem;
use App\Entity\StorageLocation;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Lots et rangements : seul le propriétaire les modifie. Les autres membres ne lisent une collection partagée
 * que par /api/members/{id}/collection (voir MemberVoter).
 *
 * @extends Voter<string, CollectionItem|StorageLocation>
 */
final class CollectionItemVoter extends Voter
{
    public const string EDIT = 'COLLECTION_EDIT';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::EDIT === $attribute && ($subject instanceof CollectionItem || $subject instanceof StorageLocation);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof User && $subject->getOwner()->getId()->equals($user->getId());
    }
}
