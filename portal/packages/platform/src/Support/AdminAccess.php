<?php

namespace HighEpsilon\Platform\Support;

use HighEpsilon\Platform\Models\User;

/** SA-05 granular administrative capabilities. Super administrators hold all; support staff hold only granted ones. */
final class AdminAccess
{
    public const CAPABILITIES = [
        'review_lawyers' => 'Review lawyer credentials and public profiles',
        'manage_accounts' => 'Suspend / reactivate accounts and process deletion requests',
        'manage_templates' => 'Manage and publish document templates',
        'manage_plans' => 'Manage subscription plan versions',
        'manage_refunds' => 'View transactions, approve refunds and resolve disputed bookings',
        'support' => 'Handle support tickets',
        'view_audit' => 'View the audit log',
        'manage_settings' => 'Edit help, policy and official links',
    ];

    public static function can(?User $user, string $capability): bool
    {
        if (! $user || $user->account_type !== 'admin' || $user->account_status !== 'active') {
            return false;
        }
        if ($user->admin_role === 'super_admin') {
            return true;
        }

        return $user->admin_role === 'support_executive' && in_array($capability, json_decode($user->admin_capabilities ?? '[]', true) ?: [], true);
    }

    public static function isSuper(?User $user): bool
    {
        return $user && $user->account_type === 'admin' && $user->admin_role === 'super_admin' && $user->account_status === 'active';
    }
}
