<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Import;

/**
 * The classification vocabulary defined by the brief. Every row receives exactly
 * one action. The CLI JSON contract only permits these values.
 */
enum Action: string
{
    case Create = 'create';
    case Update = 'update';
    case Unchanged = 'unchanged';
    case Skip = 'skip';
    case Conflict = 'conflict';
}
