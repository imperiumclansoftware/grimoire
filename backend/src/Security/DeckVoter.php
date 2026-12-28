<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Deck;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, Deck> */
final class DeckVoter extends Voter
{
    public const string VIEW = 'DECK_VIEW';
    public const string EDIT = 'DECK_EDIT';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VIEW, self::EDIT], true) && $subject instanceof Deck;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        return $subject->getOwner()->getId()->equals($user->getId()) || (self::VIEW === $attribute && $subject->isShared());
    }
}
