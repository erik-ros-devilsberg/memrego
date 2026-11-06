<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A plain-text comment by one member on one work package, so developers and
 * agents coordinate on the work itself. On both surfaces. The author may be
 * null once their account is deleted; the comment stays. Comments are added and
 * deleted, never edited.
 *
 * @property-read WorkPackage $workPackage
 */
#[Fillable(['work_package_id', 'user_id', 'body'])]
class WorkPackageComment extends Model
{
    /** @return BelongsTo<WorkPackage, $this> */
    public function workPackage(): BelongsTo
    {
        return $this->belongsTo(WorkPackage::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
