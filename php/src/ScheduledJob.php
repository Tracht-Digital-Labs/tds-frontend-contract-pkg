<?php
declare(strict_types=1);

namespace Tds\Frontend\Contract;

/** One piece of work the base API runs by itself, on a schedule (see {@see ScheduledJobSource}). */
final class ScheduledJob
{
    /**
     * @param string $id STABLE, `"<module-id>:<key>"`: the stored schedule and the last result hang on it.
     * @param string $title German, what it does ("Postfach abrufen").
     * @param string $description German, one sentence.
     * @param string $schedule default cron expression, Berlin time ("*\/5 * * * *"); an admin can change it.
     * @param \Closure(): string $run does the work and returns a short German result for the panel.
     *        It throws on failure; the message is shown to admins, so it holds no secret.
     * @param int $maxSeconds how long one run may take. A second run never starts before that.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $title,
        public readonly string $description,
        public readonly string $schedule,
        public readonly \Closure $run,
        public readonly int $maxSeconds = 60,
    ) {
    }
}
