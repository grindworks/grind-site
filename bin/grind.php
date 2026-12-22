#!/usr/bin/env php
<?php

/**
 * GrindSite Core CLI Tool
 *
 * A command-line interface for managing the GrindSite Core.
 * Runs independently without external dependencies.
 */

if (version_compare(PHP_VERSION, '8.3.0', '<')) {
    echo "\033[0;31mError: GrindSite Core CLI requires PHP 8.3.0 or higher. Your server is running PHP " . PHP_VERSION . ".\033[0m\n";
    exit(1);
}

if (php_sapi_name() !== 'cli') {
    echo "\033[0;31mError: This script can only be run from the command line.\033[0m\n";
    exit(1);
}

define('GRINDS_APP', true);

// --- Project Root Detection ---
$basePath = dirname(__DIR__);

$possiblePaths = [
    $basePath . '/src',          // 1. Standard GitHub repository structure
    $basePath,                   // 2. Flat structure (bin and src contents at same level)
    $basePath . '/public_html',  // 3. Common shared hosting (cPanel, etc.)
    $basePath . '/public',       // 4. Common VPS / Laravel-like structure
    $basePath . '/html',         // 5. Common Linux (Apache/Nginx default)
    $basePath . '/www'           // 6. Other web roots
];

$srcPath = null;
foreach ($possiblePaths as $path) {
    if (file_exists($path . '/config.php')) {
        $srcPath = $path;
        break;
    }
}

if (!$srcPath) {
    echo "\033[0;31mError: config.php not found.\033[0m\n";
    echo "\033[0;33mPlease ensure GrindSite Core is installed and this tool is placed near your document root.\033[0m\n";
    exit(1);
}

// --- Load Core System ---
require_once $srcPath . '/config.php';
require_once $srcPath . '/lib/info.php';
require_once $srcPath . '/lib/functions.php';
require_once $srcPath . '/lib/db.php';

// Initialize system to sync timezone and settings
if (function_exists('init_system')) {
    init_system();
}

/**
 * Helper class for terminal output coloring.
 */
class ConsoleColor
{
    public static function green(string $text): string
    {
        return "\033[0;32m{$text}\033[0m";
    }
    public static function red(string $text): string
    {
        return "\033[0;31m{$text}\033[0m";
    }
    public static function yellow(string $text): string
    {
        return "\033[0;33m{$text}\033[0m";
    }
    public static function blue(string $text): string
    {
        return "\033[0;34m{$text}\033[0m";
    }
    public static function cyan(string $text): string
    {
        return "\033[0;36m{$text}\033[0m";
    }
    public static function magenta(string $text): string
    {
        return "\033[0;35m{$text}\033[0m";
    }
    public static function bold(string $text): string
    {
        return "\033[1m{$text}\033[0m";
    }
    public static function gray(string $text): string
    {
        return "\033[90m{$text}\033[0m";
    }
}

/**
 * Prompts the user for input.
 */
function prompt(string $message): string
{
    echo ConsoleColor::yellow($message . " ");
    $handle = fopen("php://stdin", "r");
    $line = fgets($handle);
    fclose($handle);
    return trim((string)$line);
}

/**
 * Prompts the user for input silently (hidden characters, useful for passwords).
 */
function promptSilent(string $message): string
{
    echo ConsoleColor::yellow($message . " ");
    $os = strtolower(PHP_OS_FAMILY);
    $password = '';

    if ($os === 'windows') {
        $cmd = 'powershell -Command "$p=Read-Host -AsSecureString; $BSTR=[System.Runtime.InteropServices.Marshal]::SecureStringToBSTR($p); [System.Runtime.InteropServices.Marshal]::PtrToStringAuto($BSTR)"';
        $password = trim((string)shell_exec($cmd));
    } else {
        shell_exec('stty -echo');
        $handle = fopen("php://stdin", "r");
        $password = fgets($handle);
        fclose($handle);
        shell_exec('stty echo');
        echo "\n";
    }

    return trim((string)$password);
}

/**
 * Displays the main help message.
 */
function displayHelp(): void
{
    $version = defined('CMS_VERSION') ? CMS_VERSION : 'N/A';
    $cmsName = defined('CMS_NAME') ? CMS_NAME : 'GrindSite Core';
    $scriptName = basename($_SERVER['argv'][0] ?? 'grind');

    echo ConsoleColor::bold("{$cmsName} CLI Tool ") . ConsoleColor::green("v{$version}") . "\n\n";
    echo ConsoleColor::yellow("Usage:\n");
    echo "  php bin/{$scriptName} <command> [arguments] [options]\n\n";

    echo ConsoleColor::yellow("System & Maintenance:\n");
    echo "  " . ConsoleColor::green('status') . "                Display system status and configuration.\n";
    echo "  " . ConsoleColor::green('cache:clear') . "           Clear the page cache and temporary files.\n";
    echo "  " . ConsoleColor::green('maintenance:on') . "        Enable maintenance mode.\n";
    echo "  " . ConsoleColor::green('maintenance:off') . "       Disable maintenance mode.\n";
    echo "  " . ConsoleColor::green('rescue:fix') . "            Reset UI, disable Basic Auth & clear lockouts.\n";

    echo "\n" . ConsoleColor::yellow("Database & Data:\n");
    echo "  " . ConsoleColor::green('db:optimize') . "           Optimize the SQLite database (VACUUM).\n";
    echo "  " . ConsoleColor::green('post:index') . "            Rebuild the search index for all posts.\n";
    echo "  " . ConsoleColor::green('backup:create') . "         Create a database backup.\n";
    echo "  " . ConsoleColor::green('backup:list') . "           List available database backups.\n";
    echo "  " . ConsoleColor::green('backup:restore') . "        Restore database from a specific backup file.\n";
    echo "  " . ConsoleColor::green('migration:create') . "      Create a full migration package (DB + Uploads ZIP).\n";
    echo "  " . ConsoleColor::green('ssg:build') . "             Run Static Site Generation (Options: --diff, --full).\n";
    echo "  " . ConsoleColor::green('export:markdown') . "       Export all posts and pages as Markdown files.\n";

    echo "\n" . ConsoleColor::yellow("User Management:\n");
    echo "  " . ConsoleColor::green('user:list') . "             List all registered users.\n";
    echo "  " . ConsoleColor::green('user:create') . "           Create a new user account (Interactive).\n";
    echo "  " . ConsoleColor::green('user:reset-password') . "   Reset an existing user's password (Interactive).\n";

    echo "\n" . ConsoleColor::yellow("Extensions:\n");
    echo "  " . ConsoleColor::green('plugin:list') . "           List all available plugins and their status.\n";
    echo "  " . ConsoleColor::green('plugin:enable') . "         Enable a plugin.\n";
    echo "  " . ConsoleColor::green('plugin:disable') . "        Disable a plugin.\n";
    echo "  " . ConsoleColor::green('theme:list') . "            List all available themes.\n";
    echo "  " . ConsoleColor::green('theme:activate') . "        Activate a theme.\n";

    echo "\n" . ConsoleColor::yellow("Other:\n");
    echo "  " . ConsoleColor::green('app:version') . "           Display the application version string.\n";
    echo "  " . ConsoleColor::green('help') . "                  Display this help message.\n\n";
}

/**
 * Handles the 'status' command.
 */
function handleStatus(string $srcPath): void
{
    $version = defined('CMS_VERSION') ? CMS_VERSION : 'N/A';
    $cmsName = defined('CMS_NAME') ? CMS_NAME : 'GrindSite Core';
    $isMaintenance = file_exists($srcPath . '/.maintenance');

    echo ConsoleColor::bold(ConsoleColor::blue("{$cmsName} System Status")) . "\n";
    echo str_repeat('-', 45) . "\n";
    echo ConsoleColor::green("Version") . "        : " . ConsoleColor::bold($version) . "\n";
    echo ConsoleColor::green("PHP Version") . "    : " . ConsoleColor::bold(PHP_VERSION) . "\n";
    echo ConsoleColor::green("Timezone") . "       : " . date_default_timezone_get() . " (Current Time: " . date('Y-m-d H:i:s') . ")\n";
    echo ConsoleColor::green("Debug Mode") . "     : " . ((defined('DEBUG_MODE') && DEBUG_MODE) ? ConsoleColor::yellow('On') : 'Off') . "\n";
    echo ConsoleColor::green("Maintenance") . "    : " . ($isMaintenance ? ConsoleColor::yellow('Active') : 'Inactive') . "\n";
    echo ConsoleColor::green("Database File") . "  : " . (defined('DB_FILE') ? DB_FILE : ConsoleColor::red('Not Defined')) . "\n";
    echo ConsoleColor::green("Source Path") . "    : " . $srcPath . "\n";

    // DB Connection & Basic Stats Check
    try {
        $pdo = App::db();
        if ($pdo) {
            $postCount = $pdo->query("SELECT COUNT(*) FROM posts")->fetchColumn();
            $userCount = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
            echo ConsoleColor::green("Database") . "       : " . ConsoleColor::bold("Connected") . " (Posts: {$postCount}, Users: {$userCount})\n";
        } else {
            echo ConsoleColor::green("Database") . "       : " . ConsoleColor::red("Connection Failed") . "\n";
        }
    } catch (Exception $e) {
        echo ConsoleColor::green("Database") . "       : " . ConsoleColor::red("Error - " . $e->getMessage()) . "\n";
    }
    echo str_repeat('-', 45) . "\n";
}

/**
 * Handles 'maintenance:on' and 'maintenance:off'
 */
function handleMaintenance(string $srcPath, bool $enable): void
{
    $file = $srcPath . '/.maintenance';
    if ($enable) {
        if (file_put_contents($file, 'Maintenance mode enabled via CLI at ' . date('Y-m-d H:i:s'))) {
            echo ConsoleColor::green("✓ Maintenance mode enabled.") . "\n";
        } else {
            echo ConsoleColor::red("✗ Failed to enable maintenance mode (Check permissions).") . "\n";
            exit(1);
        }
    } else {
        if (file_exists($file)) {
            if (@unlink($file)) {
                echo ConsoleColor::green("✓ Maintenance mode disabled.") . "\n";
            } else {
                echo ConsoleColor::red("✗ Failed to disable maintenance mode (Check permissions).") . "\n";
                exit(1);
            }
        } else {
            echo ConsoleColor::yellow("- Maintenance mode is already disabled.") . "\n";
        }
    }
}

/**
 * Handles the 'cache:clear' command.
 */
function handleCacheClear(string $srcPath): void
{
    echo ConsoleColor::yellow("Clearing GrindSite Core cache...\n");
    $success = true;

    if (function_exists('clear_page_cache')) {
        try {
            clear_page_cache();
            echo "  " . ConsoleColor::green("✓") . " Page cache cleared.\n";
        } catch (Exception $e) {
            echo "  " . ConsoleColor::red("✗") . " Failed to clear page cache: " . $e->getMessage() . "\n";
            $success = false;
        }
    }

    if (function_exists('update_option')) {
        update_option('grinds_dangerous_files_cache', '', false);
        echo "  " . ConsoleColor::green("✓") . " Database system cache cleared.\n";
    }

    if (function_exists('opcache_reset')) {
        if (@opcache_reset()) {
            echo "  " . ConsoleColor::green("✓") . " PHP OPcache reset.\n";
        } else {
            echo "  " . ConsoleColor::gray("-") . " OPcache reset skipped (CLI may not have permission).\n";
        }
    }

    $tempDirs = [
        $srcPath . '/data/tmp/uploads',
        $srcPath . '/data/tmp/preview',
        $srcPath . '/assets/uploads/_preview',
    ];

    if (function_exists('grinds_delete_tree') && function_exists('grinds_secure_dir')) {
        foreach ($tempDirs as $dir) {
            if (is_dir($dir)) {
                try {
                    grinds_delete_tree($dir);
                    grinds_secure_dir($dir);
                    $relativePath = str_replace(dirname($srcPath), '', $dir);
                    echo "  " . ConsoleColor::green("✓") . " Temporary directory cleared: {$relativePath}\n";
                } catch (Exception $e) {
                    echo "  " . ConsoleColor::red("✗") . " Failed to clear {$dir}: " . $e->getMessage() . "\n";
                    $success = false;
                }
            }
        }
    }

    if ($success) {
        echo "\n" . ConsoleColor::bold(ConsoleColor::green("Cache cleared successfully!")) . "\n";
    } else {
        echo "\n" . ConsoleColor::bold(ConsoleColor::red("Cache clearing completed with errors.")) . "\n";
        exit(1);
    }
}

/**
 * Handles the 'user:list' command.
 */
function handleUserList(): void
{
    try {
        $pdo = App::db();
        if (!$pdo) throw new Exception("Database connection failed.");

        $stmt = $pdo->query("SELECT id, username, email, role, created_at FROM users ORDER BY id ASC");
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo ConsoleColor::bold(ConsoleColor::blue("Registered Users")) . "\n";
        echo str_repeat('-', 70) . "\n";
        printf("%-5s | %-20s | %-10s | %-25s\n", "ID", "Username", "Role", "Email");
        echo str_repeat('-', 70) . "\n";

        foreach ($users as $u) {
            $roleColor = $u['role'] === 'admin' ? ConsoleColor::red($u['role']) : ConsoleColor::green($u['role']);
            printf("%-5s | %-20s | %-19s | %-25s\n", $u['id'], $u['username'], $roleColor, $u['email']);
        }
        echo str_repeat('-', 70) . "\n";
    } catch (Exception $e) {
        echo ConsoleColor::red("Error: " . $e->getMessage() . "\n");
        exit(1);
    }
}

/**
 * Handles the 'user:create' command with Interactive Prompts.
 */
function handleUserCreate(array $args): void
{
    echo ConsoleColor::bold(ConsoleColor::blue("Create New User")) . "\n";
    echo ConsoleColor::gray("Leave input empty to abort at any time.\n\n");

    $username = $args[0] ?? prompt("Enter new username:");
    if (empty($username)) {
        echo ConsoleColor::red("Aborted.\n");
        exit(1);
    }

    $email = $args[1] ?? prompt("Enter email address:");
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo ConsoleColor::red("Error: Invalid email format.\n");
        exit(1);
    }

    $password = $args[2] ?? promptSilent("Enter password (hidden):");
    if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        echo ConsoleColor::red("Error: Password must be at least 8 characters long and contain both letters and numbers.\n");
        exit(1);
    }

    $role = $args[3] ?? prompt("Enter role [admin/editor] (default: editor):");
    if (empty($role)) $role = 'editor';

    if (!in_array($role, ['admin', 'editor'])) {
        echo ConsoleColor::red("Error: Role must be 'admin' or 'editor'.\n");
        exit(1);
    }

    try {
        $pdo = App::db();
        if (!$pdo) throw new Exception("Database connection failed.");

        // Check duplicates
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE LOWER(username) = LOWER(?) OR LOWER(email) = LOWER(?)");
        $stmt->execute([$username, $email]);
        if ($stmt->fetchColumn() > 0) {
            throw new Exception("Username or Email already exists.");
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $now = date('Y-m-d H:i:s');

        $stmt = $pdo->prepare("INSERT INTO users (username, password, email, role, created_at) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$username, $hash, $email, $role, $now]);

        echo "\n" . ConsoleColor::green("✓ User '{$username}' ({$role}) created successfully.\n");
    } catch (Exception $e) {
        echo ConsoleColor::red("Error: " . $e->getMessage() . "\n");
        exit(1);
    }
}

/**
 * Handles the 'user:reset-password' command with Interactive Prompts and Session Invalidation.
 */
function handleUserResetPassword(array $args): void
{
    echo ConsoleColor::bold(ConsoleColor::blue("Reset User Password")) . "\n\n";

    $username = $args[0] ?? prompt("Enter target username:");
    if (empty($username)) {
        echo ConsoleColor::red("Aborted.\n");
        exit(1);
    }

    $newPassword = $args[1] ?? promptSilent("Enter new password (hidden):");

    if (strlen($newPassword) < 8 || !preg_match('/[A-Za-z]/', $newPassword) || !preg_match('/[0-9]/', $newPassword)) {
        echo ConsoleColor::red("Error: Password must be at least 8 characters long and contain both letters and numbers.\n");
        exit(1);
    }

    echo "\n" . ConsoleColor::yellow("Attempting to reset password for user: ") . ConsoleColor::bold($username) . "\n";

    try {
        $pdo = App::db();
        if (!$pdo) throw new Exception("Database connection failed.");

        $stmt = $pdo->prepare("SELECT id, username FROM users WHERE LOWER(username) = LOWER(?)");
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            throw new Exception("User '{$username}' not found.");
        }

        $hash = password_hash($newPassword, PASSWORD_DEFAULT);

        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$hash, $user['id']]);
            $pdo->prepare("DELETE FROM user_tokens WHERE user_id = ?")->execute([$user['id']]);
            $pdo->prepare("DELETE FROM username_login_attempts WHERE username = ?")->execute([$user['username']]);
            $pdo->commit();

            // Clear active sessions using the core user function if available
            if (function_exists('grinds_invalidate_user_sessions')) {
                grinds_invalidate_user_sessions($user['id']);
            }

            echo ConsoleColor::green("✓ Password for user '{$user['username']}' has been successfully reset.\n");
            echo ConsoleColor::gray("  (Active sessions and login lockouts for this user have been cleared.)\n");
        } catch (Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
    } catch (Exception $e) {
        echo ConsoleColor::red("\nAn error occurred: " . $e->getMessage() . "\n");
        exit(1);
    }
}

/**
 * Handles the 'backup:create' command.
 */
function handleBackupCreate(string $srcPath): void
{
    echo ConsoleColor::yellow("Creating database backup...\n");

    $dbFile = defined('DB_FILE') ? DB_FILE : $srcPath . '/data/data.db';
    if (!file_exists($dbFile)) {
        echo ConsoleColor::red("Error: Database file not found at {$dbFile}\n");
        exit(1);
    }

    $backupDir = $srcPath . '/data/backups';
    if (!is_dir($backupDir)) {
        if (!@mkdir($backupDir, 0775, true)) {
            echo ConsoleColor::red("Error: Failed to create backup directory at {$backupDir}. Check permissions.\n");
            exit(1);
        }
    }

    $timestamp = date('Ymd_His');
    $filename = 'cli_backup_' . $timestamp . '.db';
    $fullPath = $backupDir . '/' . $filename;

    if (function_exists('grinds_create_backup')) {
        try {
            grinds_create_backup($filename);
            echo ConsoleColor::green("✓ Backup created successfully: \n  ") . ConsoleColor::gray($fullPath) . "\n";

            if (function_exists('get_option') && function_exists('grinds_rotate_backups')) {
                $limit = (int)get_option('backup_retention_limit', 10);
                if ($limit > 0) {
                    grinds_rotate_backups('cli_backup_', $limit);
                    echo ConsoleColor::gray("  (Rotation policy applied: Max {$limit} backups.)\n");
                }
            }
        } catch (Exception $e) {
            echo ConsoleColor::red("✗ Failed to create backup: " . $e->getMessage() . "\n");
            exit(1);
        }
    } else {
        // Disconnect global connection to release lock safely for fallback copy
        global $pdo;
        $pdo = null;
        App::bind('db', null);
        if (function_exists('gc_collect_cycles')) gc_collect_cycles();

        // Fallback
        if (copy($dbFile, $fullPath)) {
            echo ConsoleColor::green("✓ Backup created successfully (Fallback copy): \n  ") . ConsoleColor::gray($fullPath) . "\n";
        } else {
            echo ConsoleColor::red("✗ Failed to copy database file.\n");
            exit(1);
        }
    }
}

/**
 * Handles the 'backup:list' command.
 */
function handleBackupList(string $srcPath): void
{
    $backupDir = $srcPath . '/data/backups';
    if (!is_dir($backupDir)) {
        echo "No backup directory found.\n";
        return;
    }

    $files = glob($backupDir . '/*.db');
    if (empty($files)) {
        echo "No database backups found.\n";
        return;
    }

    // Sort by modification time, newest first
    usort($files, function ($a, $b) {
        return filemtime($b) - filemtime($a);
    });

    echo ConsoleColor::bold(ConsoleColor::blue("Database Backups")) . "\n";
    echo str_repeat('-', 70) . "\n";
    printf("%-35s | %-12s | %-19s\n", "Filename", "Size", "Date Created");
    echo str_repeat('-', 70) . "\n";

    foreach ($files as $file) {
        $filename = basename($file);
        $size = filesize($file);
        $sizeStr = ($size >= 1048576) ? round($size / 1048576, 2) . ' MB' : round($size / 1024, 2) . ' KB';
        $date = date('Y-m-d H:i:s', filemtime($file));

        $color = str_starts_with($filename, 'cli_backup') ? ConsoleColor::cyan($filename) : $filename;

        printf("%-44s | %-12s | %-19s\n", $color, $sizeStr, $date);
    }
    echo str_repeat('-', 70) . "\n";
    echo ConsoleColor::gray("Files highlighted in cyan were created via CLI.\n");
}

/**
 * Handles the 'backup:restore' command.
 */
function handleBackupRestore(array $args, string $srcPath): void
{
    if (count($args) < 1) {
        echo ConsoleColor::red("Error: Missing backup filename.\n");
        echo ConsoleColor::yellow("Usage:\n");
        echo "  php bin/grind backup:restore <filename>\n";
        exit(1);
    }

    $filename = basename($args[0]);
    $backupFile = $srcPath . '/data/backups/' . $filename;
    $dbFile = defined('DB_FILE') ? DB_FILE : $srcPath . '/data/data.db';

    if (!file_exists($backupFile)) {
        echo ConsoleColor::red("Error: Backup file '{$filename}' not found in data/backups/.\n");
        exit(1);
    }

    echo ConsoleColor::red(ConsoleColor::bold("WARNING: This will OVERWRITE your current database with the selected backup.")) . "\n";
    echo "Backup File : " . ConsoleColor::cyan($filename) . "\n";
    echo "Current DB  : " . ConsoleColor::yellow(basename($dbFile)) . "\n\n";

    $confirm = prompt("Are you sure you want to proceed? Type '" . ConsoleColor::bold("yes") . "' to confirm:");
    if (strtolower($confirm) !== 'yes') {
        echo ConsoleColor::gray("Aborted.\n");
        exit(0);
    }

    echo "\n" . ConsoleColor::yellow("Restoring database...\n");

    // Close active connection
    global $pdo;
    $pdo = null;
    App::bind('db', null);
    if (function_exists('gc_collect_cycles')) gc_collect_cycles();
    usleep(200000); // Wait for locks to clear

    // Create a safety backup of the current DB just in case
    @copy($dbFile, $dbFile . '.emergency_bak');

    // Remove WAL and SHM files to prevent corruption after replacing main DB
    @unlink($dbFile . '-wal');
    @unlink($dbFile . '-shm');

    if (copy($backupFile, $dbFile)) {
        echo ConsoleColor::green("✓ Database restored successfully from {$filename}.\n");

        // Auto clear cache to reflect old data
        if (function_exists('clear_page_cache')) {
            clear_page_cache();
            echo ConsoleColor::gray("  (Page cache has been cleared automatically.)\n");
        }
    } else {
        // Rollback
        @copy($dbFile . '.emergency_bak', $dbFile);
        echo ConsoleColor::red("✗ Failed to restore database. Operation rolled back.\n");
        exit(1);
    }
}

/**
 * Handles the 'db:optimize' command.
 */
function handleDbOptimize(): void
{
    if (!function_exists('grinds_optimize_database')) {
        echo ConsoleColor::red("Error: Core function 'grinds_optimize_database' not found.\n");
        exit(1);
    }

    echo ConsoleColor::yellow("Optimizing database (VACUUM)... This may take a moment.\n");

    try {
        grinds_optimize_database(false);
        echo ConsoleColor::green("✓ Database optimized successfully.\n");
    } catch (Exception $e) {
        echo ConsoleColor::red("✗ Optimization failed: " . $e->getMessage() . "\n");
        exit(1);
    }
}

/**
 * Handles the 'post:index' command.
 */
function handlePostIndex(): void
{
    if (!function_exists('grinds_rebuild_post_index')) {
        echo ConsoleColor::red("Error: Core function 'grinds_rebuild_post_index' not found.\n");
        exit(1);
    }

    echo ConsoleColor::yellow("Rebuilding search index for all posts...\n");

    // Prevent timeouts
    @set_time_limit(0);
    @ini_set('memory_limit', '512M');

    try {
        $pdo = App::db();
        if (!$pdo) throw new Exception("Database connection failed.");

        $processed = grinds_rebuild_post_index($pdo);
        echo ConsoleColor::green("✓ Search index rebuilt successfully. ({$processed} posts processed)\n");
    } catch (Exception $e) {
        echo ConsoleColor::red("✗ Index rebuild failed: " . $e->getMessage() . "\n");
        exit(1);
    }
}

/**
 * Handles the 'plugin:list' command.
 */
function handlePluginList(string $srcPath): void
{
    echo ConsoleColor::bold("Plugin Status") . "\n";
    echo str_repeat('-', 45) . "\n";
    $pluginDir = $srcPath . '/plugins';

    if (!is_dir($pluginDir)) {
        echo ConsoleColor::red("Plugin directory not found at {$pluginDir}\n");
        return;
    }

    $plugins = glob($pluginDir . '/*.php');
    if (empty($plugins)) {
        echo "No plugins found in '{$pluginDir}'.\n";
        return;
    }

    $allPlugins = [];
    foreach ($plugins as $pluginFile) {
        $filename = basename($pluginFile);
        $allPlugins[$filename] = (strpos($filename, '_') === 0) ? 'inactive' : 'active';
    }

    ksort($allPlugins, SORT_NATURAL);

    foreach ($allPlugins as $plugin => $status) {
        if ($status === 'active') {
            echo ConsoleColor::green("  [✓] Active  : ") . $plugin . "\n";
        } else {
            echo ConsoleColor::gray("  [✗] Inactive: ") . $plugin . "\n";
        }
    }
    echo str_repeat('-', 45) . "\n";
    echo ConsoleColor::gray("To disable a plugin, prefix its filename with an underscore (_).\n");
}

/**
 * Handles enabling or disabling a plugin.
 */
function handlePluginToggle(array $args, string $srcPath, string $mode): void
{
    if (count($args) < 1) {
        echo ConsoleColor::red("Error: Missing plugin name.\n");
        echo ConsoleColor::yellow("Usage:\n");
        echo "  php bin/grind plugin:{$mode} <plugin_filename.php>\n";
        exit(1);
    }

    $pluginName = $args[0];
    $pluginDir = $srcPath . '/plugins';

    if (strpos($pluginName, '/') !== false || strpos($pluginName, '\\') !== false || $pluginName === '.' || $pluginName === '..') {
        echo ConsoleColor::red("Error: Invalid plugin name '{$pluginName}'.\n");
        exit(1);
    }

    $activeName = ltrim($pluginName, '_');
    $inactiveName = '_' . $activeName;

    $activePath = $pluginDir . '/' . $activeName;
    $inactivePath = $pluginDir . '/' . $inactiveName;

    if ($mode === 'enable') {
        if (!file_exists($inactivePath)) {
            if (file_exists($activePath)) {
                echo ConsoleColor::yellow("Plugin '{$activeName}' is already enabled.\n");
            } else {
                echo ConsoleColor::red("Error: Plugin '{$pluginName}' not found or is not in a disabled state.\n");
            }
            exit(1);
        }

        if (@rename($inactivePath, $activePath)) {
            if (function_exists('clear_page_cache')) clear_page_cache();
            echo ConsoleColor::green("✓ Plugin '{$activeName}' enabled successfully.\n");
        } else {
            echo ConsoleColor::red("✗ Failed to enable plugin. Check file permissions for the 'plugins' directory.\n");
            exit(1);
        }
    } elseif ($mode === 'disable') {
        if (!file_exists($activePath)) {
            if (file_exists($inactivePath)) {
                echo ConsoleColor::yellow("Plugin '{$activeName}' is already disabled.\n");
            } else {
                echo ConsoleColor::red("Error: Plugin '{$pluginName}' not found or is not in an active state.\n");
            }
            exit(1);
        }

        if (@rename($activePath, $inactivePath)) {
            if (function_exists('clear_page_cache')) clear_page_cache();
            echo ConsoleColor::green("✓ Plugin '{$activeName}' disabled successfully.\n");
        } else {
            echo ConsoleColor::red("✗ Failed to disable plugin. Check file permissions for the 'plugins' directory.\n");
            exit(1);
        }
    }
}

/**
 * Handles the 'theme:list' command.
 */
function handleThemeList(): void
{
    if (!function_exists('get_available_themes') || !function_exists('get_option')) {
        echo ConsoleColor::red("Error: Core functions for theme management not found.\n");
        exit(1);
    }

    echo ConsoleColor::bold("Available Themes") . "\n";
    echo str_repeat('-', 45) . "\n";

    $availableThemes = get_available_themes();
    $activeTheme = get_option('site_theme', 'default');

    if (empty($availableThemes)) {
        echo "No themes found in the 'theme' directory.\n";
        return;
    }

    ksort($availableThemes, SORT_NATURAL);

    foreach ($availableThemes as $slug => $name) {
        if ($slug === $activeTheme) {
            echo ConsoleColor::green("  [✓] Active: ") . ConsoleColor::bold($name) . ConsoleColor::gray(" ({$slug})") . "\n";
        } else {
            echo "        - " . $name . ConsoleColor::gray(" ({$slug})") . "\n";
        }
    }
}

/**
 * Handles the 'theme:activate' command.
 */
function handleThemeActivate(array $args): void
{
    if (count($args) < 1) {
        echo ConsoleColor::red("Error: Missing theme slug.\n");
        echo ConsoleColor::yellow("Usage:\n");
        echo "  php bin/grind theme:activate <theme_slug>\n";
        exit(1);
    }

    $slug = $args[0];

    if (!function_exists('get_available_themes') || !function_exists('update_option') || !function_exists('get_option')) {
        echo ConsoleColor::red("Error: Core functions for theme management not found.\n");
        exit(1);
    }

    $availableThemes = get_available_themes();

    if (!array_key_exists($slug, $availableThemes)) {
        echo ConsoleColor::red("Error: Theme '{$slug}' not found.\n");
        echo ConsoleColor::yellow("Available themes:\n");
        foreach ($availableThemes as $s => $n) {
            echo "  - {$s}\n";
        }
        exit(1);
    }

    if (get_option('site_theme') === $slug) {
        echo ConsoleColor::yellow("Theme '{$slug}' is already active.\n");
        exit(0);
    }

    update_option('site_theme', $slug);
    echo ConsoleColor::green("✓ Theme '{$slug}' activated successfully.\n");

    if (function_exists('clear_page_cache')) {
        clear_page_cache();
        echo ConsoleColor::gray("  (Page cache has been cleared.)\n");
    }
}

/**
 * Handles the 'app:version' command.
 */
function handleAppVersion(): void
{
    $version = defined('CMS_VERSION') ? CMS_VERSION : 'N/A';
    echo $version;
}

/**
 * Handles the 'migration:create' command.
 */
function handleMigrationCreate(string $srcPath): void
{
    echo ConsoleColor::yellow("Creating migration package...\n");

    if (!class_exists('ZipArchive')) {
        echo ConsoleColor::red("Error: PHP Zip extension is required but not installed.\n");
        exit(1);
    }
    if (!function_exists('grinds_db_snapshot') || !class_exists('FileManager')) {
        echo ConsoleColor::red("Error: Core functions for migration are missing.\n");
        exit(1);
    }
    if (function_exists('grinds_set_high_load_mode')) {
        grinds_set_high_load_mode();
    }

    $uid = substr(hash('sha256', uniqid((string)rand(), true)), 0, 16);

    $tmpDir = $srcPath . '/data/tmp';
    if (!is_dir($tmpDir)) {
        @mkdir($tmpDir, 0775, true);
    }
    $zipFile = "{$tmpDir}/migration_package_{$uid}.zip";
    $safeDbFile = "{$tmpDir}/migration_safe_{$uid}.db";
    $uploadDir = $srcPath . '/assets/uploads';

    echo "  " . ConsoleColor::gray("1/4") . " Creating database snapshot...\n";
    try {
        grinds_db_snapshot($safeDbFile);
    } catch (Exception $e) {
        echo ConsoleColor::red("✗ Failed to create database snapshot: " . $e->getMessage() . "\n");
        exit(1);
    }

    echo "  " . ConsoleColor::gray("2/4") . " Initializing archive...\n";
    $zip = new ZipArchive();
    if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
        echo ConsoleColor::red("✗ Cannot create zip file at {$zipFile}. Check permissions.\n");
        @unlink($safeDbFile);
        exit(1);
    }

    $zipPassword = function_exists('get_option') ? get_option('backup_zip_password', '') : '';
    if ($zipPassword !== '') {
        $zip->setPassword($zipPassword);
    }

    $dbName = basename(DB_FILE);
    $zip->addFile($safeDbFile, 'data/' . $dbName);
    if ($zipPassword !== '') $zip->setEncryptionName('data/' . $dbName, ZipArchive::EM_AES_256);

    $configPath = $srcPath . '/config.php';
    if (file_exists($configPath)) {
        $origConfig = file_get_contents($configPath);
        $configContent = grinds_prepare_migration_config($origConfig, $dbName);
        $zip->addFromString('config.php', $configContent);
        if ($zipPassword !== '') $zip->setEncryptionName('config.php', ZipArchive::EM_AES_256);
    }

    echo "  " . ConsoleColor::gray("3/4") . " Archiving uploaded files...\n";
    $files = [];
    if (is_dir($uploadDir)) {
        $files = iterator_to_array(FileManager::scanDirectory($uploadDir));
    }

    $totalFiles = count($files);
    $processed = 0;
    foreach ($files as $filePath) {
        $realFilePath = realpath((string)$filePath);
        $realUploadDir = realpath($uploadDir);
        if ($realFilePath && $realUploadDir) {
            $normRealFilePath = str_replace('\\', '/', $realFilePath);
            $normRealUploadDir = rtrim(str_replace('\\', '/', $realUploadDir), '/') . '/';
            if (stripos($normRealFilePath, $normRealUploadDir) === 0) {
                $relativePath = 'assets/uploads/' . ltrim(substr($normRealFilePath, strlen($normRealUploadDir)), '/');
                if (is_readable($realFilePath)) {
                    $zip->addFile($realFilePath, $relativePath);
                    if ($zipPassword !== '') {
                        $zip->setEncryptionName($relativePath, ZipArchive::EM_AES_256);
                    }
                }
            }
        }
        $processed++;
        $percent = $totalFiles > 0 ? floor(($processed / $totalFiles) * 100) : 100;
        echo "\r      " . ConsoleColor::green(str_pad("{$processed}/{$totalFiles}", 10)) . " [" . str_pad(str_repeat('=', (int)($percent / 2)), 50) . "] {$percent}%";
    }
    echo "\n";

    echo "  " . ConsoleColor::gray("4/4") . " Finalizing package...\n";
    $zip->close();
    @unlink($safeDbFile);

    echo ConsoleColor::green("\n✓ Migration package created successfully: \n  ") . ConsoleColor::gray($zipFile) . "\n";
    echo ConsoleColor::yellow("  Please download this file via FTP. (Do not leave it on the server.)\n");
}

/**
 * Handles the 'rescue:fix' command.
 * Instantly restores UI layout, disables debug mode, clears lockouts, and regenerates .htaccess.
 */
function handleRescueFix(string $srcPath): void
{
    echo ConsoleColor::yellow("Executing Emergency Rescue Fix...\n");

    try {
        $pdo = App::db();
        if (!$pdo) throw new Exception("Database connection failed.");

        // 1. Reset admin layout
        $pdo->exec("INSERT OR REPLACE INTO settings (key, value, autoload) VALUES ('admin_layout', 'sidebar', 1)");
        echo "  " . ConsoleColor::green("✓") . " Admin layout reset to sidebar.\n";

        // 2. Disable debug mode
        $pdo->exec("INSERT OR REPLACE INTO settings (key, value, autoload) VALUES ('debug_mode', '0', 1)");
        echo "  " . ConsoleColor::green("✓") . " Debug mode disabled.\n";

        // 3. Clear lockouts
        $pdo->exec("DELETE FROM login_attempts");
        $pdo->exec("DELETE FROM username_login_attempts");
        echo "  " . ConsoleColor::green("✓") . " Login lockouts cleared.\n";

        // 4. Regenerate root .htaccess
        require_once $srcPath . '/lib/htaccess_generator.php';
        $htContent = grinds_get_htaccess_content(false);
        @file_put_contents($srcPath . '/.htaccess', $htContent);
        echo "  " . ConsoleColor::green("✓") . " Root .htaccess regenerated.\n";

        // 5. Disable Basic Auth in admin directory
        $adminHtaccess = $srcPath . '/admin/.htaccess';
        if (file_exists($adminHtaccess)) {
            @rename($adminHtaccess, $adminHtaccess . '_bak_' . date('YmdHis'));
            echo "  " . ConsoleColor::green("✓") . " Admin Basic Auth disabled (admin/.htaccess renamed).\n";
        }

        // 6. Clear cache
        if (function_exists('clear_page_cache')) {
            clear_page_cache();
            echo "  " . ConsoleColor::green("✓") . " Page cache cleared.\n";
        }

        echo "\n" . ConsoleColor::bold(ConsoleColor::green("System rescued successfully!")) . "\n";
    } catch (Exception $e) {
        echo "\n" . ConsoleColor::red("✗ Rescue failed: " . $e->getMessage()) . "\n";
        exit(1);
    }
}

/**
 * Handles the 'ssg:build' command.
 * Generates a completely static site representation via CLI.
 */
function handleSsgBuild(array $args, string $srcPath): void
{
    // Check for ZipArchive
    if (!class_exists('ZipArchive')) {
        echo ConsoleColor::red("Error: PHP Zip extension is missing. It is required for SSG export.\n");
        exit(1);
    }

    echo ConsoleColor::yellow("Starting Static Site Generation (SSG)...\n");

    // Remove time and memory limits for heavy builds
    @set_time_limit(0);
    @ini_set('memory_limit', '-1');

    // SSG environment definitions
    if (!defined('GRINDS_IS_SSG')) define('GRINDS_IS_SSG', true);
    require_once $srcPath . '/lib/front.php';
    require_once $srcPath . '/lib/functions/plugins.php';
    require_once $srcPath . '/lib/GrindsSSG.php';

    $pdo = App::db();
    if (!$pdo) {
        echo ConsoleColor::red("✗ Database connection failed.\n");
        exit(1);
    }

    // Determine export mode
    $mode = in_array('--diff', $args) ? 'diff' : 'full';

    // Config setup
    $baseUrl = function_exists('get_option') ? get_option('ssg_base_url', '') : '';
    foreach ($args as $arg) {
        if (str_starts_with($arg, '--url=')) {
            $baseUrl = substr($arg, 6);
        }
    }

    $buildId = 'cli_' . date('YmdHis');

    // Set up mock session
    if (session_status() === PHP_SESSION_NONE) {
        // Session is not started in CLI, but $_SESSION variable is available
        $_SESSION = [];
    }

    // Execute init step
    $ssgInit = new GrindsSSG($pdo, [
        'step' => 'init',
        'buildId' => $buildId,
        'mode' => $mode,
        'baseUrl' => $baseUrl,
        'formEndpoint' => get_option('ssg_form_endpoint', ''),
        'searchScope' => get_option('ssg_search_scope', 'title_body'),
        'maxResults' => get_option('ssg_max_results', 1000),
        'searchChunkSize' => get_option('ssg_search_chunk_size', 500)
    ]);

    echo "  " . ConsoleColor::gray("1/5") . " Initializing & Gathering pages...\n";
    $initRes = $ssgInit->run('init', []);
    if (empty($initRes['success'])) {
        echo ConsoleColor::red("✗ Initialization failed.\n");
        exit(1);
    }
    $pages = $initRes['pages'] ?? [];
    $totalPages = count($pages);
    echo "    Found {$totalPages} pages to generate.\n";

    echo "  " . ConsoleColor::gray("2/5") . " Rendering HTML pages...\n";
    $renderedCount = 0;
    $batchSize = 20;

    // Create an instance for generation (step is not init)
    $ssgGen = new GrindsSSG($pdo, ['buildId' => $buildId]);

    if ($totalPages > 0) {
        for ($i = 0; $i < $totalPages; $i += $batchSize) {
            $batch = array_slice($pages, $i, $batchSize);
            $ssgGen->run('generate_pages', ['pages' => $batch]);

            $renderedCount += count($batch);
            $percent = floor(($renderedCount / $totalPages) * 100);
            echo "\r      Rendered {$renderedCount}/{$totalPages} [{$percent}%]";
        }
    }
    echo "\n";

    echo "  " . ConsoleColor::gray("3/5") . " Extracting and copying assets...\n";
    $scanRes = $ssgGen->run('scan_assets', []);

    $assetOffset = 0;
    $assetDone = false;
    $assetsCopied = 0;
    while (!$assetDone) {
        $copyRes = $ssgGen->run('copy_assets', ['offset' => $assetOffset, 'limit' => 100]);
        $assetsCopied += $copyRes['processed'] ?? 0;
        $assetOffset = $copyRes['next_offset'] ?? 0;
        $assetDone = $copyRes['done'] ?? true;

        $percent = ($scanRes['total'] ?? 1) > 0 ? floor(($assetsCopied / $scanRes['total']) * 100) : 100;
        echo "\r      Copied {$assetsCopied}/" . ($scanRes['total'] ?? '?') . " [{$percent}%]";
    }
    echo "\n";

    echo "  " . ConsoleColor::gray("4/5") . " Generating Search Index & Feeds...\n";
    $genAssetsDone = false;
    $searchOffset = 0;
    $chunkIndex = 0;
    $manifest = ['files' => []];

    while (!$genAssetsDone) {
        $genRes = $ssgGen->run('generate_assets', [
            'search_offset' => $searchOffset,
            'chunk_index' => $chunkIndex,
            'manifest' => $manifest
        ]);

        if (!empty($genRes['in_progress'])) {
            $searchOffset = $genRes['search_offset'];
            $chunkIndex = $genRes['chunk_index'];
            $manifest = $genRes['manifest'];
        } else {
            $genAssetsDone = true;
        }
    }
    echo "    Done.\n";

    echo "  " . ConsoleColor::gray("5/5") . " Packaging ZIP Archive...\n";
    $zipRes = $ssgGen->run('finalize', []);

    // API returns a relative URL, but the physical path is in the tmp directory
    $zipFile = $srcPath . '/data/tmp/static_site_' . $buildId . '.zip';

    if (file_exists($zipFile)) {
        echo "\n" . ConsoleColor::bold(ConsoleColor::green("✓ SSG Build Completed Successfully!")) . "\n";
        echo "  Output File: " . ConsoleColor::cyan($zipFile) . "\n";
    } else {
        echo ConsoleColor::red("✗ Failed to create ZIP archive.\n");
        exit(1);
    }
}

/**
 * Helper for Markdown Export CLI
 */
function grinds_cli_blocks_to_markdown(string $contentJson): string
{
    $data = json_decode($contentJson, true);
    if (!is_array($data) || empty($data['blocks'])) {
        $text = strip_tags($contentJson, '<p><br><h1><h2><h3><h4><ul><ol><li><blockquote><pre><code>');
        $text = str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n\n", $text);
        return trim(strip_tags($text));
    }

    $htmlToMarkdown = function ($html) {
        $safeReplace = function ($pattern, $replacement, $subject) {
            if (!is_string($subject)) return '';
            $result = @preg_replace($pattern, $replacement, $subject);
            return ($result === null) ? $subject : $result;
        };
        $md = str_replace(['<br>', '<br/>', '<br />'], "\n", is_string($html) ? $html : '');
        $md = $safeReplace('/<(b|strong)\b[^>]*+>((?:[^<]++|<(?!\/\1>))*+)<\/\1>/is', '**$2**', $md);
        $md = $safeReplace('/<(i|em)\b[^>]*+>((?:[^<]++|<(?!\/\1>))*+)<\/\1>/is', '*$2*', $md);
        $md = $safeReplace('/<(s|strike|del)\b[^>]*+>((?:[^<]++|<(?!\/\1>))*+)<\/\1>/is', '~~$2~~', $md);
        $md = $safeReplace('/<code\b[^>]*+>((?:[^<]++|<(?!\/code>))*+)<\/code>/is', '`$1`', $md);

        // Escape brackets in link text to prevent Markdown syntax collision
        $md = preg_replace_callback('/<a\b[^>]*+href=["\']([^"\']++)["\'][^>]*+>((?:[^<]++|<(?!\/a>))*+)<\/a>/is', function ($m) {
            $text = str_replace(['[', ']'], ['\[', '\]'], $m[2]);
            return "[{$text}]({$m[1]})";
        }, $md) ?? $md;
        return html_entity_decode(strip_tags($md), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    };

    $md = "";
    foreach ($data['blocks'] as $block) {
        $type = $block['type'] ?? '';
        $bData = is_array($block['data'] ?? null) ? $block['data'] : [];

        if ($type === 'password_protect') {
            $md .= "\n\n> **[Password Protected Content Below]**\n\n";
            break;
        }

        switch ($type) {
            case 'header':
                $levelStr = str_replace('h', '', is_string($bData['level'] ?? null) ? $bData['level'] : '2');
                $level = (int)$levelStr ?: 2;
                $prefix = str_repeat('#', $level);
                $text = $htmlToMarkdown(is_string($bData['text'] ?? null) ? $bData['text'] : '');
                $md .= "\n\n{$prefix} {$text}\n\n";
                break;
            case 'paragraph':
                $text = $htmlToMarkdown(is_string($bData['text'] ?? null) ? $bData['text'] : '');
                $md .= "\n\n{$text}\n\n";
                break;
            case 'list':
                $style = is_string($bData['style'] ?? null) ? $bData['style'] : 'unordered';
                $items = is_array($bData['items'] ?? null) ? $bData['items'] : [];
                $md .= "\n\n";
                foreach ($items as $idx => $item) {
                    $itemText = $htmlToMarkdown(is_string($item) ? $item : '');
                    if ($style === 'ordered') {
                        $md .= ($idx + 1) . ". {$itemText}\n";
                    } else {
                        $md .= "- {$itemText}\n";
                    }
                }
                $md .= "\n\n";
                break;
            case 'image':
                $url = is_string($bData['url'] ?? null) ? $bData['url'] : '';
                $alt = is_string($bData['alt'] ?? $bData['caption'] ?? null) ? ($bData['alt'] ?? $bData['caption']) : 'image';
                $alt = html_entity_decode(strip_tags($alt), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $safeAlt = str_replace(['[', ']'], ['\[', '\]'], $alt);
                $md .= "\n\n![{$safeAlt}]({$url})\n\n";
                break;
            case 'code':
                $lang = is_string($bData['language'] ?? null) ? $bData['language'] : 'plaintext';
                $code = is_string($bData['code'] ?? null) ? $bData['code'] : '';
                $md .= "\n\n```{$lang}\n{$code}\n```\n\n";
                break;
            case 'quote':
                $text = $htmlToMarkdown(is_string($bData['text'] ?? null) ? $bData['text'] : '');
                $cite = is_string($bData['cite'] ?? null) ? $bData['cite'] : '';
                $md .= "\n\n> " . str_replace("\n", "\n> ", $text);
                if ($cite) $md .= "\n> — {$cite}";
                $md .= "\n\n";
                break;
            case 'divider':
                $md .= "\n\n---\n\n";
                break;
            case 'html':
                $md .= "\n\n" . (is_string($bData['code'] ?? null) ? $bData['code'] : '') . "\n\n";
                break;
            case 'table':
                if (!empty($bData['content']) && is_array($bData['content'])) {
                    $md .= "\n\n";
                    foreach ($bData['content'] as $rIdx => $row) {
                        if (!is_array($row)) continue;
                        $md .= "|";
                        foreach ($row as $cell) {
                            $cellText = str_replace('|', '&#124;', $htmlToMarkdown(is_string($cell) ? $cell : ''));
                            $md .= " {$cellText} |";
                        }
                        $md .= "\n";
                        // Add separator line for header row
                        if ($rIdx === 0 && !empty($bData['withHeadings'])) {
                            $md .= "|";
                            foreach ($row as $cell) {
                                $md .= "---|";
                            }
                            $md .= "\n";
                        }
                    }
                    $md .= "\n\n";
                }
                break;
            case 'proscons':
                $pTitle = $htmlToMarkdown(is_string($bData['pros_title'] ?? null) ? $bData['pros_title'] : 'Pros');
                $cTitle = $htmlToMarkdown(is_string($bData['cons_title'] ?? null) ? $bData['cons_title'] : 'Cons');
                $md .= "\n\n### {$pTitle}\n";
                $prosItems = is_array($bData['pros_items'] ?? null) ? $bData['pros_items'] : [];
                foreach ($prosItems as $item) {
                    $itemText = is_string($item) ? $item : '';
                    if (trim($itemText)) $md .= "- [x] " . $htmlToMarkdown($itemText) . "\n";
                }
                $md .= "\n### {$cTitle}\n";
                $consItems = is_array($bData['cons_items'] ?? null) ? $bData['cons_items'] : [];
                foreach ($consItems as $item) {
                    $itemText = is_string($item) ? $item : '';
                    if (trim($itemText)) $md .= "- [ ] " . $htmlToMarkdown($itemText) . "\n";
                }
                $md .= "\n\n";
                break;
            case 'step':
                $md .= "\n\n";
                $items = is_array($bData['items'] ?? null) ? $bData['items'] : [];
                foreach ($items as $idx => $item) {
                    if (!is_array($item)) continue;
                    $stepTitle = $htmlToMarkdown(is_string($item['title'] ?? null) ? $item['title'] : '');
                    $stepDesc = $htmlToMarkdown(is_string($item['desc'] ?? null) ? $item['desc'] : '');
                    $md .= "#### Step " . ($idx + 1) . ": {$stepTitle}\n";
                    if ($stepDesc) $md .= "{$stepDesc}\n";
                    $md .= "\n";
                }
                $md .= "\n";
                break;
            case 'accordion':
                $md .= "\n\n";
                $items = is_array($bData['items'] ?? null) ? $bData['items'] : [];
                foreach ($items as $item) {
                    if (!is_array($item)) continue;
                    $q = $htmlToMarkdown(is_string($item['title'] ?? null) ? $item['title'] : '');
                    $a = $htmlToMarkdown(is_string($item['content'] ?? null) ? $item['content'] : '');
                    $md .= "**Q. {$q}**\n\n> A. " . str_replace("\n", "\n> ", $a) . "\n\n";
                }
                $md .= "\n";
                break;
            default:
                // For complex blocks, try to extract plain text as fallback
                $fallback = '';
                array_walk_recursive($bData, function ($value, $key) use (&$fallback) {
                    if (is_string($value) && !preg_match('/^https?:\/\//i', $value)) {
                        $fallback .= strip_tags($value) . " ";
                    }
                });
                $fallback = trim($fallback);
                if ($fallback) $md .= "\n\n<!-- {$type} block -->\n{$fallback}\n\n";
                break;
        }
    }
    return preg_replace("/\n{3,}/", "\n\n", trim($md));
}

/**
 * Handles the 'export:markdown' command.
 */
function handleExportMarkdown(string $srcPath): void
{
    echo ConsoleColor::yellow("Exporting posts and pages to Markdown...\n");

    if (!class_exists('ZipArchive')) {
        echo ConsoleColor::red("Error: PHP Zip extension is required but not installed.\n");
        exit(1);
    }

    @set_time_limit(0);
    @ini_set('memory_limit', '-1');

    $pdo = App::db();
    if (!$pdo) {
        echo ConsoleColor::red("✗ Database connection failed.\n");
        exit(1);
    }

    $tmpDir = $srcPath . '/data/tmp';
    if (!is_dir($tmpDir)) @mkdir($tmpDir, 0775, true);

    $zipFilename = 'markdown_export_' . date('Ymd_His') . '.zip';
    $zipPath = $tmpDir . '/' . $zipFilename;

    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
        echo ConsoleColor::red("✗ Cannot create zip file at {$zipPath}.\n");
        exit(1);
    }

    $zipPassword = function_exists('get_option') ? get_option('backup_zip_password', '') : '';
    if ($zipPassword !== '') {
        $zip->setPassword($zipPassword);
    }

    $repo = new PostRepository($pdo);
    $total = $repo->count(['type' => ['post', 'page'], 'status' => 'all']);

    if ($total === 0) {
        $zip->close();
        echo "  " . ConsoleColor::yellow("No posts or pages found to export.") . "\n";
        return;
    }

    echo "  Found {$total} items. Processing...\n";

    $batchSize = 100;
    $offset = 0;
    $processed = 0;

    while (true) {
        $posts = $repo->fetch(['type' => ['post', 'page'], 'status' => 'all'], $batchSize, $offset, 'p.id ASC');
        if (empty($posts)) break;

        if (function_exists('grinds_attach_tags')) {
            grinds_attach_tags($posts);
        }

        foreach ($posts as $post) {
            // Build YAML Frontmatter
            $fm = "---\n";
            $cleanTitle = str_replace(["\r", "\n"], ' ', html_entity_decode(strip_tags($post['title'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $fm .= "title: \"" . addcslashes($cleanTitle, '"\\') . "\"\n";
            $fm .= "slug: \"{$post['slug']}\"\n";
            $fm .= "type: \"{$post['type']}\"\n";
            $fm .= "status: \"{$post['status']}\"\n";

            $date = $post['published_at'] ?: $post['created_at'];
            if ($date) $fm .= "date: " . date('c', strtotime($date)) . "\n";

            $updated = $post['updated_at'] ?: $date;
            if ($updated) $fm .= "lastmod: " . date('c', strtotime($updated)) . "\n";

            if (!empty($post['category_name'])) {
                $fm .= "category: \"{$post['category_name']}\"\n";
            }

            if (!empty($post['tags'])) {
                $fm .= "tags:\n";
                foreach (array_column($post['tags'], 'name') as $tag) {
                    $fm .= "  - \"{$tag}\"\n";
                }
            }

            if (!empty($post['description'])) {
                $cleanDesc = str_replace(["\r", "\n"], ' ', html_entity_decode(strip_tags($post['description']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $fm .= "description: \"" . addcslashes($cleanDesc, '"\\') . "\"\n";
            }

            $fm .= "---\n\n";

            // Convert Content blocks into Markdown
            $markdownBody = grinds_cli_blocks_to_markdown($post['content'] ?? '');
            $fileContent = $fm . $markdownBody;

            // Group by category/type
            $folder = ($post['type'] === 'page') ? 'pages' : 'posts';
            if ($post['type'] === 'post' && !empty($post['category_slug'])) {
                $safeCat = preg_replace('/[^a-zA-Z0-9_\-]/', '_', strtolower($post['category_slug']));
                if ($safeCat !== '') $folder .= '/' . $safeCat;
            }

            $filename = "{$folder}/{$post['slug']}.md";
            $zip->addFromString($filename, $fileContent);

            if (!empty($zipPassword) && method_exists($zip, 'setEncryptionName')) {
                $zip->setEncryptionName($filename, ZipArchive::EM_AES_256);
            }
            $processed++;
        }

        $percent = floor(($processed / $total) * 100);
        echo "\r    Processed {$processed}/{$total} [{$percent}%]";

        $offset += $batchSize;
        if (function_exists('gc_collect_cycles')) gc_collect_cycles();
    }

    $zip->close();
    echo ConsoleColor::green("\n✓ Export completed successfully!\n") . "  Output: " . ConsoleColor::cyan($zipPath) . "\n";
}

// --- Main Application Logic ---
$argv = $_SERVER['argv'];
array_shift($argv); // Remove script name
$command = $argv[0] ?? 'help';
array_shift($argv); // Remove command name
$args = $argv;

switch ($command) {
    case 'status':
        handleStatus($srcPath);
        break;

    case 'maintenance:on':
        handleMaintenance($srcPath, true);
        break;

    case 'maintenance:off':
        handleMaintenance($srcPath, false);
        break;

    case 'cache:clear':
        handleCacheClear($srcPath);
        break;

    case 'user:list':
        handleUserList();
        break;

    case 'user:create':
        handleUserCreate($args);
        break;

    case 'user:reset-password':
        handleUserResetPassword($args);
        break;

    case 'db:optimize':
        handleDbOptimize();
        break;

    case 'post:index':
        handlePostIndex();
        break;

    case 'plugin:list':
        handlePluginList($srcPath);
        break;

    case 'plugin:enable':
        handlePluginToggle($args, $srcPath, 'enable');
        break;

    case 'plugin:disable':
        handlePluginToggle($args, $srcPath, 'disable');
        break;

    case 'theme:list':
        handleThemeList();
        break;

    case 'theme:activate':
        handleThemeActivate($args);
        break;

    case 'app:version':
        handleAppVersion();
        break;

    case 'migration:create':
        handleMigrationCreate($srcPath);
        break;

    case 'backup:create':
        handleBackupCreate($srcPath);
        break;

    case 'backup:list':
        handleBackupList($srcPath);
        break;

    case 'backup:restore':
        handleBackupRestore($args, $srcPath);
        break;

    case 'rescue:fix':
        handleRescueFix($srcPath);
        break;

    case 'ssg:build':
        handleSsgBuild($args, $srcPath);
        break;

    case 'export:markdown':
        handleExportMarkdown($srcPath);
        break;

    case 'help':
        displayHelp();
        break;

    default:
        echo ConsoleColor::red("Error: Unknown command '{$command}'\n\n");
        displayHelp();
        exit(1);
}

if ($command !== 'app:version') {
    echo "\n";
}
exit(0);
