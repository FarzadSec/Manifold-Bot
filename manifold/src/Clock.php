<?php
// Manifold Bot: the time the service lifecycle (reminders, end of service, deletion) runs
// on. It is the system time, except in a cron job started from the command line with
// MB_TEST_NOW set, which the integration tests use to move a service through its days.

final class ManifoldClock
{
    public static function now(): int
    {
        if (PHP_SAPI === 'cli') {
            $fixed = getenv('MB_TEST_NOW');
            if (is_string($fixed) && ctype_digit($fixed)) {
                return (int) $fixed;
            }
        }
        return time();
    }
}
