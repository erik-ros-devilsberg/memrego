<?php

namespace App\Actions\WorkPackages;

use App\Events\ProjectChanged;
use App\Models\WorkPackage;
use App\Models\WorkPackageStatus;

/**
 * The status of a work-package update (human or agent), handed to the action
 * of that move: start, finish or reopen. Without a move it saves the caller's
 * edits and tells them. Either way the call sends one notification.
 */
final class MoveWorkPackage
{
    public function __construct(
        private StartWorkPackage $start,
        private FinishWorkPackage $finish,
        private ReopenWorkPackage $reopen,
    ) {}

    public function handle(WorkPackage $workPackage, ?WorkPackageStatus $to): void
    {
        match ($to) {
            null, $workPackage->getOriginal('status') => $this->save($workPackage),
            WorkPackageStatus::IN_PROGRESS => $this->start->handle($workPackage),
            WorkPackageStatus::DONE => $this->finish->handle($workPackage),
            WorkPackageStatus::OPEN => $this->reopen->handle($workPackage),
        };
    }

    /**
     * A 422 when the move's own rules refuse it, before anything is written
     * (and before the caller checks who may make it, as the endpoints always have).
     */
    public function refuseIllegal(WorkPackage $workPackage, WorkPackageStatus $to): void
    {
        match ($to) {
            WorkPackageStatus::IN_PROGRESS => $this->start->guard($workPackage),
            WorkPackageStatus::DONE => $this->finish->guard($workPackage),
            WorkPackageStatus::OPEN => null,
        };
    }

    private function save(WorkPackage $workPackage): void
    {
        $workPackage->save();
        ProjectChanged::send($workPackage->sprint->project, $workPackage);
    }
}
