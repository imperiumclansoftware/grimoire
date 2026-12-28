<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Lecture de la collection d'un membre : lui-même, ou tout membre si elle est partagée.
 *
 * @extends Voter<string, User>
 */
final class MemberVoter extends Voter
{
    public const string VIEW_COLLECTION = 'MEMBER_VIEW_COLLECTION';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::VIEW_COLLECTION === $attribute && $subject instanceof User;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof User && ($subject->isCollectionShared() || $subject->getId()->equals($user->getId()));
    }
}
