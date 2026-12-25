<?php
// Manifold Bot: a folder for one run's backup files, outside the web root, with a random name
// and open to the bot's own account only. It is removed when the run ends.

final class ManifoldPrivateDir
{
    /** The folder's path, or null when none can be made. */
    public static function make(): ?string
    {
        // storage/ is the fallback for a host whose temporary folder cannot be written; its
        // .htaccess serves nothing.
        foreach ([sys_get_temp_dir(), dirname(__DIR__, 2) . '/storage/cache'] as $base) {
            $dir = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . 'manifold-bot-' . bin2hex(random_bytes(16));
            if (@mkdir($dir, 0700, true)) {
                register_shutdown_function(static function () use ($dir): void {
                    foreach (glob($dir . '/*') ?: [] as $file) {
                        @unlink($file);
                    }
                    @rmdir($dir);
                });
                return $dir;
            }
        }
        error_log('backup: no folder can be made for the backup files');
        return null;
    }
}
