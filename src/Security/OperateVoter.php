<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Who may use the web pages: a signed-in operator, or anyone at all in the demo.
 *
 * @extends Voter<string, null>
 */
final class OperateVoter extends Voter
{
    public const string OPERATE = 'OPERATE';

    public function __construct(
        private readonly AccessDecisionManagerInterface $decisions,
        private readonly bool $publicDemo,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::OPERATE === $attribute;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return $this->publicDemo || $this->decisions->decide($token, ['ROLE_OPERATOR']);
    }
}
