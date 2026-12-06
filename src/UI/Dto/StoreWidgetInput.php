<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\UI\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The input of the admin "create widget" action, mapped from the request by
 * Symfony's `#[MapRequestPayload]`: a form-urlencoded body or a JSON body.
 * The constraints are Symfony's attributes; a violation answers 422 before
 * the action runs.
 *
 * The request is built once by the adapter's request factory, which unslashes
 * WordPress's slashed superglobals, so `O'Brien` arrives as `O'Brien`.
 */
final readonly class StoreWidgetInput
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 191)]
        public string $name = '',
    ) {}
}
