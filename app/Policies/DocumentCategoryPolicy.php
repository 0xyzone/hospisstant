<?php

namespace App\Policies;

use App\Models\DocumentCategory;
use App\Models\User;

class DocumentCategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('categories.manage') || $user->can('documents.view');
    }

    public function view(User $user, DocumentCategory $category): bool
    {
        return $user->can('categories.manage') || $user->can('documents.view');
    }

    public function create(User $user): bool
    {
        return $user->can('categories.manage');
    }

    public function update(User $user, DocumentCategory $category): bool
    {
        return $user->can('categories.manage');
    }

    public function delete(User $user, DocumentCategory $category): bool
    {
        return $user->can('categories.manage') && ! $category->is_system;
    }
}
