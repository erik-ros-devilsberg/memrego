<?php

namespace App\Live;

/**
 * The readable lines of a notification, for the event log. Changes of the
 * same type that read the same are told together: one by name ("Story "Login"
 * moved to done"), several by count ("2 requests moved to done"). A request
 * is named with its number too ("Request #12 "Login" edited"). In the order
 * the call changed them, so its root comes first.
 */
class LiveMessages
{
    private const NOUNS = [
        'project' => ['Project', 'projects'],
        'request' => ['Request', 'requests'],
        'story' => ['Story', 'stories'],
        'sprint' => ['Sprint', 'sprints'],
        'work_package' => ['Work package', 'work packages'],
        'roadmap' => ['Roadmap', 'roadmaps'],
        'milestone' => ['Milestone', 'milestones'],
    ];

    // In the words the pages use for each status.
    private const STATUS_WORDS = [
        'sprint' => ['in_progress' => 'running', 'review' => 'ready for review'],
        'story' => ['in_sprint' => 'in sprint'],
    ];

    private const WORK_PACKAGE_STEPS = ['open' => 'reopened', 'in_progress' => 'started', 'done' => 'done'];

    /**
     * @param  array<int, array<string, mixed>>  $changes
     * @return array<int, string>
     */
    public static function for(array $changes): array
    {
        $groups = [];
        foreach ($changes as $change) {
            $groups[$change['type'].'|'.self::what($change)][] = $change;
        }

        return array_values(array_map(function (array $group) {
            [$noun, $plural] = self::NOUNS[$group[0]['type']];
            $what = self::what($group[0]);
            if (count($group) > 1) {
                return $what === 'created' ? count($group)." new {$plural}" : count($group)." {$plural} {$what}";
            }
            $title = $group[0]['title'];
            $number = $group[0]['type'] === 'request' ? " #{$group[0]['wire']['id']}" : '';

            return match (true) {
                $what === 'created' && $number !== '' => "New request{$number}: {$title}",
                $what === 'created' => 'New '.strtolower($noun)." \"{$title}\"",
                default => "{$noun}{$number} \"{$title}\" {$what}",
            };
        }, $groups));
    }

    /**
     * What happened to the item, in words: created, deleted, a status move, or edited.
     *
     * @param  array<string, mixed>  $change
     */
    private static function what(array $change): string
    {
        return match (true) {
            $change['action'] === 'created' => 'created',
            $change['action'] === 'deleted' => 'deleted',
            ! $change['status_changed'] => 'edited',
            $change['type'] === 'work_package' => self::WORK_PACKAGE_STEPS[$change['status']] ?? $change['status'],
            $change['type'] === 'roadmap' => $change['status'],
            default => 'moved to '.(self::STATUS_WORDS[$change['type']][$change['status']] ?? $change['status']),
        };
    }
}
