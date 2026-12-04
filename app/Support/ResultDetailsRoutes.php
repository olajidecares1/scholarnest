<?php

namespace App\Support;

use App\Models\School;

/**
 * Where the result-details pages link to: the School Admin's routes, or a
 * class teacher's in the staff portal (when the School Admin allows class
 * teachers to manage exam tokens).
 *
 * The confirmation, sending history, Send on WhatsApp and WhatsApp
 * broadcast pages are one set of views for both. Each link goes through
 * url() with a short key, never a route name, so a class teacher's page
 * never links into the School Admin's area.
 */
final class ResultDetailsRoutes
{
    private const ADMIN = [
        'send' => 'result-pins.details.send',
        'preview' => 'result-pins.details.preview',
        'history' => 'result-pins.details.history',
        'retry' => 'result-pins.details.retry',
        'whatsapp' => 'result-pins.details.whatsapp',
        'whatsapp-queue' => 'result-pins.details.whatsapp-queue',
        'broadcast' => 'result-pins.details.broadcast',
        'contacts' => 'result-pins.details.contacts',
        'tokens' => 'result-pins.index',
        'results' => 'results.index',
        'student' => 'students.show',
    ];

    private const STAFF = [
        'send' => 'staff.tokens.details.send',
        'preview' => 'staff.tokens.details.preview',
        'history' => 'staff.tokens.details.history',
        'retry' => 'staff.tokens.details.retry',
        'whatsapp' => 'staff.tokens.details.whatsapp',
        'whatsapp-queue' => 'staff.tokens.details.whatsapp-queue',
        'broadcast' => 'staff.tokens.details.broadcast',
        'contacts' => 'staff.tokens.details.contacts',
        'tokens' => 'staff.tokens.index',
        'results' => 'staff.results.index',
        // A class teacher edits a pupil's parent contacts on My Class.
        'student' => 'staff.students.index',
    ];

    private function __construct(private readonly ?School $staffSchool) {}

    public static function admin(): self
    {
        return new self(null);
    }

    /** A class teacher's, in this school's staff portal. */
    public static function staff(School $school): self
    {
        return new self($school);
    }

    public function isStaff(): bool
    {
        return $this->staffSchool !== null;
    }

    /** The page layout component. */
    public function layout(): string
    {
        return $this->isStaff() ? 'staff-layout' : 'dashboard-layout';
    }

    /**
     * @param  array<int|string, mixed>|mixed  $parameters  as for route()
     */
    public function url(string $key, mixed $parameters = []): string
    {
        $parameters = is_array($parameters) ? $parameters : [$parameters];

        if (! $this->isStaff()) {
            return route(self::ADMIN[$key], $parameters);
        }

        // My Class lists the whole class: no pupil in the address.
        if ($key === 'student') {
            return route(self::STAFF[$key], [$this->staffSchool]);
        }

        return route(self::STAFF[$key], [$this->staffSchool, ...$parameters]);
    }
}
