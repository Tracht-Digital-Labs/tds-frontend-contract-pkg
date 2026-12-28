<?php
declare(strict_types=1);

namespace Tds\Frontend\Contract;

/**
 * Optional {@see Module} capability: work the module wants done regularly.
 *
 * The base API runs due jobs itself, stores each one's schedule and last result
 * and shows them in the panel under "Zeitpläne".
 *
 * ### Rules
 *
 * - **Cheap and safe to call.** `scheduledJobs()` is asked on every tick, before
 *   the module knows whether anything is due: no queries, no container lookups.
 *   Resolve services inside `run`.
 * - **A run can come late, or be missed.** The host starts no process of its own,
 *   so a job does all the work that is due, not "the work of the last 5 minutes".
 * - **Nobody is signed in.** `UserContext` is anonymous inside `run`.
 * - **Bounded.** Handle a batch and leave the rest for the next run.
 */
interface ScheduledJobSource
{
    /** @return list<ScheduledJob> */
    public function scheduledJobs(): array;
}
