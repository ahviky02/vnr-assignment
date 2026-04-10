<?php

namespace App\Policies;

use App\Models\User;

class AnalyticsPolicy
{
    /**
     * Determine if the user can view analytics dashboard
     */
    public function view(User $user): bool
    {
        return in_array($user->role, ['admin', 'manager']);
    }

    /**
     * Determine if the user can export data
     */
    public function export(User $user): bool
    {
        return in_array($user->role, ['admin', 'manager']);
    }

    /**
     * Determine if the user can trigger data aggregation
     */
    public function aggregate(User $user): bool
    {
        return $user->role === 'admin';
    }

    /**
     * Determine if the user can modify analytics data
     */
    public function modify(User $user): bool
    {
        return $user->role === 'admin';
    }

    /**
     * Determine if the user can access admin features
     */
    public function admin(User $user): bool
    {
        return $user->role === 'admin';
    }
}
