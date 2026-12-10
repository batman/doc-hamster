<?php

declare(strict_types=1);

namespace App\Modules;

/**
 * What docHamster promises modules (D-041, docs/modules/BUILDING.md). VERSION goes up only when a promise breaks;
 * a module states the version it was built for ("api" in its Steckbrief) and is refused or switched off when it
 * does not fit (A65, A66).
 */
final class ModuleApi
{
    public const int VERSION = 1;

    /**
     * Point 79 (A174): goes up whenever docHamster offers modules something new (nothing breaks). A module states the
     * lowest level it needs ("api_level"); a docHamster below it refuses to install it and says to update docHamster.
     * 1 = the start, 2 = roleRight(), can() and the check of menuEntry(), 3 = assistantTool(), proposalKind() and
     * propose() (point 83).
     */
    public const int LEVEL = 3;

    /** The rights a module can ask for (F14 a); the owner grants them at install, an update asks for new ones again. */
    public const array RIGHTS = ['documents_read', 'documents_write', 'bookings_read', 'bookings_write', 'network'];

    /** The events a module can listen to (ModuleContext::on). */
    public const array EVENTS = ['document.created', 'document.recognised', 'booking.created', 'link.confirmed'];

    /** Which right an event needs. */
    public const array EVENT_RIGHT = ['document.created' => 'documents_read', 'document.recognised' => 'documents_read', 'booking.created' => 'bookings_read', 'link.confirmed' => 'bookings_read'];
}
