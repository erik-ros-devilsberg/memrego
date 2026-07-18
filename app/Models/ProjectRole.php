<?php

namespace App\Models;

/**
 * The per-project pivot roles (`project_user.role`), in the agile vocabulary.
 *
 * A `final` const class matching the status classes (SprintStatus etc.) — the
 * column stores a plain string validated against this set.
 */
final class ProjectRole
{
    public const PRODUCT_OWNER = 'product-owner';

    public const DEVELOPER = 'developer';

    public const STAKEHOLDER = 'stakeholder';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::PRODUCT_OWNER, self::DEVELOPER, self::STAKEHOLDER];
    }

    /**
     * The roles a product-owner may assign — everything except product-owner.
     * Granting product-owner is reserved for admins.
     *
     * @return list<string>
     */
    public static function ownerAssignable(): array
    {
        return [self::DEVELOPER, self::STAKEHOLDER];
    }

    /**
     * The roles the given actor may assign on the given project: every role for
     * an admin, the non-owner roles for a product-owner, nothing for anyone else.
     *
     * @return list<string>
     */
    public static function assignableBy(User $actor, Project $project): array
    {
        if ($actor->is_admin) {
            return self::all();
        }

        $role = $project->users()
            ->where('users.id', $actor->id)
            ->value('project_user.role');

        return $role === self::PRODUCT_OWNER ? self::ownerAssignable() : [];
    }
}
