<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Every page of the AkademicNest Team (Super Admin) portal, grouped, with the
 * permission each one needs. The single answer to "what may this person
 * open?": the desktop sidebar, the phone's More sheet, the bottom bar and the
 * Previous/Next strip all read it, so a team member with a limited role sees
 * only what they can open, never a link that ends in "Forbidden".
 */
final class SuperAdminNavigation
{
    /** Group => [[route, label, permission|null], ...] */
    private const GROUPS = [
        'Overview' => [
            ['super-admin.dashboard', 'Dashboard', null],
            ['super-admin.analytics.index', 'Analytics', 'manage_analytics'],
            ['super-admin.notes.index', 'Notes', null],
        ],
        'Schools & Billing' => [
            ['super-admin.schools.index', 'Schools', 'manage_schools'],
            ['super-admin.subscriptions.index', 'Subscriptions', 'manage_subscriptions'],
            ['super-admin.payments.index', 'Payments', 'manage_payments'],
            ['super-admin.payment-settings.index', 'Payment Settings', 'manage_settings'],
            ['super-admin.plans.pricing.edit', 'Plan Pricing', 'manage_settings'],
            ['super-admin.result-pins.index', 'Result PINs', 'manage_result_pins'],
        ],
        'Exams & Documents' => [
            ['super-admin.cbt.index', 'CBT', 'manage_cbt'],
            ['super-admin.cbt.uploads.index', 'Upload CBT', 'manage_cbt'],
            ['super-admin.document-templates.index', 'Templates', 'manage_settings'],
        ],
        'People & Support' => [
            ['super-admin.users.index', 'Users', 'manage_users'],
            ['super-admin.roles.index', 'Roles & Permissions', 'manage_roles'],
            ['super-admin.support-tickets.index', 'Support Tickets', 'manage_support_tickets'],
            ['super-admin.communications.index', 'Communications', 'manage_communications'],
            ['super-admin.reports.index', 'Reports', 'manage_reports'],
        ],
        'Website & Content' => [
            ['super-admin.cms.index', 'CMS', 'manage_cms'],
            ['super-admin.legal.index', 'Legal Documents', 'manage_legal'],
            ['super-admin.media.index', 'Media', 'manage_media'],
            ['super-admin.themes.index', 'Themes', 'manage_themes'],
        ],
        'Platform' => [
            ['super-admin.settings.whatsapp', 'WhatsApp', 'manage_settings'],
            ['super-admin.settings.index', 'System Settings', 'manage_settings'],
            ['super-admin.audit-logs.index', 'Audit Logs', 'manage_audit_logs'],
            ['super-admin.security.index', 'Security', 'manage_security'],
        ],
    ];

    /** How many areas need a permission: what "full access" opens. */
    public static function areaCount(): int
    {
        return collect(self::GROUPS)->flatten(1)->filter(fn (array $item) => $item[2] !== null)->count();
    }

    /** How many of those areas $user may open. */
    public static function areaCountFor(User $user): int
    {
        return collect(self::GROUPS)->flatten(1)->filter(fn (array $item) => $item[2] !== null && $user->hasPermission($item[2]))->count();
    }

    /** Whether $user may open the page behind $route (an unknown route: yes). */
    public static function allows(User $user, string $route): bool
    {
        $section = fn (string $name) => (string) str($name)->beforeLast('.');

        foreach (self::GROUPS as $items) {
            foreach ($items as [$name, , $permission]) {
                // The page itself, or another in its section (schools.create
                // goes with schools.index).
                if ($name === $route || $section($name) === $section($route)) {
                    return $permission === null || $user->hasPermission($permission);
                }
            }
        }

        return true;
    }

    /**
     * The pages $user may open, by group.
     *
     * @return array<string, list<array{route: string, label: string, url: string, icon: string, description: string, active: bool}>>
     */
    public static function groupsFor(User $user): array
    {
        $groups = [];

        foreach (self::GROUPS as $title => $items) {
            $visible = [];

            foreach ($items as [$route, $label, $permission]) {
                if (! Route::has($route) || ($permission !== null && ! $user->hasPermission($permission))) {
                    continue;
                }

                $visible[] = [
                    'route' => $route,
                    'label' => $label,
                    'url' => route($route),
                    'icon' => SidebarMeta::icon($route),
                    'description' => SidebarMeta::description($route),
                    'active' => self::isActive($route),
                ];
            }

            if ($visible !== []) {
                $groups[$title] = $visible;
            }
        }

        return $groups;
    }

    /** @return list<array{route: string, label: string, url: string, icon: string, description: string, active: bool}> */
    public static function itemsFor(User $user): array
    {
        return array_merge(...array_values(self::groupsFor($user)) ?: [[]]);
    }

    /** The current page belongs to $route's section (its index, show, edit...). */
    public static function isActive(string $route): bool
    {
        // A page with no section of its own (the dashboard) is active only
        // on itself: "super-admin.*" would light it up on every page.
        if (substr_count($route, '.') < 2) {
            return request()->routeIs($route);
        }

        // The CBT uploader is its own entry, not part of "CBT".
        if ($route === 'super-admin.cbt.index') {
            return request()->routeIs('super-admin.cbt.*') && ! request()->routeIs('super-admin.cbt.uploads.*');
        }

        if ($route === 'super-admin.settings.whatsapp') {
            return request()->routeIs('super-admin.settings.whatsapp*');
        }

        if ($route === 'super-admin.settings.index') {
            return request()->routeIs('super-admin.settings.index', 'super-admin.settings.update');
        }

        if ($route === 'super-admin.plans.pricing.edit') {
            return request()->routeIs('super-admin.plans.*');
        }

        return request()->routeIs(str($route)->beforeLast('.').'.*') || request()->routeIs($route);
    }
}
