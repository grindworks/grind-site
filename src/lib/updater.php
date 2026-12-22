<?php

/**
 * Manage system updates.
 * Ultimate Rank: Fully asynchronous, memory-safe, with Dry Run & Atomic Rollback.
 */
if (!defined('GRINDS_APP'))
  exit;

class GrindsUpdater
{
  const UPDATE_URL = 'https://raw.githubusercontent.com/grindworks/grind-site/main/update.json';

  private ?PDO $pdo;

  /** @var string[] Files that applyUpdate() created and rollback() must remove. */
  private array $createdFiles = [];

  public function __construct(?PDO $pdo)
  {
    $this->pdo = $pdo;
  }

  /**
   * Check for available updates.
   */
  public function check(int $timeout = 5): array
  {
    $currentVersion = defined('CMS_VERSION') ? CMS_VERSION : '';
    $result = [
      'has_update' => false,
      'current' => $currentVersion,
      'remote' => []
    ];

    // Add cache-buster to prevent GitHub's 5-minute Raw URL caching
    $fetchUrl = self::UPDATE_URL . '?t=' . time();
    // Fetch remote JSON (Uses grinds_fetch_url which already has SSRF protection)
    $json = grinds_fetch_url($fetchUrl, [
      'timeout' => $timeout,
      'user_agent' => 'GrindsCMS/' . $currentVersion
    ]);

    // Report a failed check so the UI does not claim the site is up to date
    if ($json === false || $json === '') {
      $result['error'] = true;
      return $result;
    }

    $remoteInfo = json_decode($json, true);
    if (!is_array($remoteInfo) || !isset($remoteInfo['version'])) {
      $result['error'] = true;
      return $result;
    }

    // Save latest version to database for UI badges
    if (isset($remoteInfo['version']) && function_exists('update_option')) {
      update_option('latest_version', $remoteInfo['version']);
      update_option('last_update_check', time());
    }

    // Compare versions
    if (isset($remoteInfo['version']) && version_compare($remoteInfo['version'], $currentVersion, '>')) {
      $result['has_update'] = true;
      $result['remote'] = $remoteInfo;
    }

    return $result;
  }

  /**
   * Memory-safe streaming download bypassing memory_limit.
   * Includes Strict SSRF Protection (Protocol Restriction & Private IP Blocking).
   */
  public function downloadDirect(string $url, string $destPath): bool
  {
    if (function_exists('grinds_download_file')) {
      return grinds_download_file($url, $destPath, [
        'timeout' => 120,
        'max_size' => 100 * 1024 * 1024,
        'user_agent' => 'GrindsCMS/' . (defined('CMS_VERSION') ? CMS_VERSION : 'Unknown'),
        'block_private_ip' => true
      ]);
    }
    throw new Exception("Core function grinds_download_file is missing.");
  }

  /**
   * Extract ZIP archive and return the actual source directory path.
   */
  public function extractPackage(string $zipFilePath, string $extractPath): string
  {
    if (!class_exists('ZipArchive')) throw new Exception("ZipArchive extension required.");

    $zip = new ZipArchive;
    if ($zip->open($zipFilePath) !== TRUE) throw new Exception("Failed to open ZIP package.");

    if (!is_dir($extractPath)) @mkdir($extractPath, 0775, true);

    // Prevent Zip Bomb & Zip Slip
    $maxTotalSize = 100 * 1024 * 1024;
    $totalSize = 0;

    for ($i = 0; $i < $zip->numFiles; $i++) {
      $stat = $zip->statIndex($i);
      if ($stat === false) {
        $zip->close();
        throw new Exception("Failed to read the ZIP package.");
      }

      $totalSize += $stat['size'];
      if ($totalSize > $maxTotalSize) {
        $zip->close();
        throw new Exception("ZIP file exceeds maximum allowed size (Zip Bomb Protection).");
      }

      $filename = $zip->getNameIndex($i);
      // Prevent Zip Slip, Absolute path injection, and Null-byte injection
      if (str_contains($filename, "\0") || str_contains($filename, '../') || str_contains($filename, '..\\')) continue;
      // Sanitize to relative path, removing absolute path prefixes (e.g., C:\, /)
      $safeFilename = preg_replace('/^([a-zA-Z]:\\\\|\/)+/', '', str_replace('\\', '/', $filename));
      if (empty($safeFilename) || str_starts_with($safeFilename, '__MACOSX/')) continue;

      $target = $extractPath . '/' . $safeFilename;
      if (str_starts_with($safeFilename, '/')) continue; // Must be strictly relative

      if (str_ends_with($filename, '/')) {
        if (!is_dir($target)) @mkdir($target, 0775, true);
      } else {
        $dir = dirname($target);
        if (!is_dir($dir)) @mkdir($dir, 0775, true);

        // Stream extraction to prevent memory issues and timeouts
        $fpStream = $zip->getStream($filename);
        $dest = $fpStream !== false ? @fopen($target, 'wb') : false;
        $written = $dest ? @stream_copy_to_stream($fpStream, $dest) : false;
        $closed = $dest && fclose($dest);
        if ($fpStream !== false) fclose($fpStream);

        // A full disk cuts the file short without an error, so compare the size
        clearstatcache(true, $target);
        if (!$closed || $written !== $stat['size'] || @filesize($target) !== $stat['size']) {
          $zip->close();
          throw new Exception("Failed to write extracted file: " . $safeFilename);
        }
      }
    }
    $zip->close();

    // Find the 'src' root inside the extracted folder
    $sourceDir = $extractPath . '/';
    $items = @scandir($extractPath) ?: [];
    foreach ($items as $f) {
      if ($f !== '.' && $f !== '..' && is_dir($extractPath . '/' . $f) && $f !== '__MACOSX') {
        if (is_dir($extractPath . '/' . $f . '/src')) {
          $sourceDir = $extractPath . '/' . $f . '/src/';
          break;
        } elseif (basename($f) === 'src') {
          $sourceDir = $extractPath . '/src/';
          break;
        }
      }
    }
    return $sourceDir;
  }

  /**
   * Pre-flight Check: Ensure all target paths are writable before touching anything.
   */
  public function dryRun(string $sourceDir, string $targetDir, array $exclude): void
  {
    $iterator = $this->getFilteredIterator($sourceDir, $exclude);
    $sourceLen = strlen(str_replace('\\', '/', realpath($sourceDir) ?: $sourceDir));
    $unwritable = [];

    foreach ($iterator as $item) {
      $itemPath = str_replace('\\', '/', $item->getPathname());
      $relPath = ltrim(substr($itemPath, $sourceLen), '/');
      $target = $targetDir . '/' . $relPath;

      if (file_exists($target)) {
        if (!is_writable($target)) $unwritable[] = $relPath;
      } else {
        $dir = dirname($target);
        while (!file_exists($dir) && $dir !== '/' && $dir !== '.' && $dir !== dirname($dir)) {
          $dir = dirname($dir);
        }
        if (!is_writable($dir)) $unwritable[] = dirname($relPath);
      }
    }

    if (!empty($unwritable)) {
      $list = implode(', ', array_slice(array_unique($unwritable), 0, 5));
      if (count($unwritable) > 5) $list .= ' and ' . (count($unwritable) - 5) . ' more';
      throw new Exception("Pre-flight check failed. Permission denied for: " . $list);
    }
  }

  /**
   * Backup current files that will be overwritten.
   */
  public function backupCoreFiles(string $sourceDir, string $targetDir, string $backupDir, array $exclude): void
  {
    if (!is_dir($backupDir)) @mkdir($backupDir, 0775, true);
    $iterator = $this->getFilteredIterator($sourceDir, $exclude);
    $sourceLen = strlen(str_replace('\\', '/', realpath($sourceDir) ?: $sourceDir));

    foreach ($iterator as $item) {
      if ($item->isDir()) continue;

      $itemPath = str_replace('\\', '/', $item->getPathname());
      $relPath = ltrim(substr($itemPath, $sourceLen), '/');
      $currentTarget = $targetDir . '/' . $relPath;
      $backupTarget = $backupDir . '/' . $relPath;

      if (file_exists($currentTarget)) {
        $bDir = dirname($backupTarget);
        if (!is_dir($bDir)) @mkdir($bDir, 0775, true);
        if (!@copy($currentTarget, $backupTarget)) {
          throw new Exception("Failed to back up: " . $relPath);
        }
      }
    }
  }

  /**
   * List bundled themes and skins that are absent from the site, as exclude paths.
   * A site that removed a bundled theme or skin keeps it removed.
   */
  public function getMissingBundledAssets(string $sourceDir, string $targetDir): array
  {
    $missing = [];
    foreach (['theme', 'admin/skins'] as $base) {
      $srcBase = $sourceDir . '/' . $base;
      if (!is_dir($srcBase) || !is_dir($targetDir . '/' . $base)) continue;
      foreach (new DirectoryIterator($srcBase) as $entry) {
        if ($entry->isDot()) continue;
        $relPath = $base . '/' . $entry->getFilename();
        if (!file_exists($targetDir . '/' . $relPath)) {
          $missing[] = $relPath;
        }
      }
    }
    return $missing;
  }

  /**
   * Copy theme and skin files that the update will change into $preserveDir.
   * The rollback backup is deleted after a successful update, so this copy is what lets users recover their edits.
   *
   * @return int Number of files preserved.
   */
  public function preserveChangedThemeFiles(string $sourceDir, string $targetDir, string $preserveDir, array $exclude): int
  {
    $iterator = $this->getFilteredIterator($sourceDir, $exclude);
    $sourceLen = strlen(str_replace('\\', '/', realpath($sourceDir) ?: $sourceDir));
    $count = 0;

    foreach ($iterator as $item) {
      if ($item->isDir()) continue;
      $itemPath = str_replace('\\', '/', $item->getPathname());
      $relPath = ltrim(substr($itemPath, $sourceLen), '/');
      if (!str_starts_with($relPath, 'theme/') && !str_starts_with($relPath, 'admin/skins/')) continue;

      $currentTarget = $targetDir . '/' . $relPath;
      if (!is_file($currentTarget)) continue;
      if (hash_file('sha256', $currentTarget) === hash_file('sha256', $item->getPathname())) continue;

      $dest = $preserveDir . '/' . $relPath;
      if (!is_dir(dirname($dest))) @mkdir(dirname($dest), 0775, true);
      if (!@copy($currentTarget, $dest)) {
        throw new Exception("Failed to preserve: " . $relPath);
      }
      $count++;
    }
    return $count;
  }

  /**
   * Keep only the newest $keep subdirectories of $baseDir.
   */
  public function rotateDirs(string $baseDir, int $keep): void
  {
    if (!is_dir($baseDir)) return;
    $dirs = [];
    foreach (new DirectoryIterator($baseDir) as $entry) {
      if ($entry->isDir() && !$entry->isDot()) $dirs[] = $entry->getPathname();
    }
    sort($dirs);
    foreach (array_slice($dirs, 0, max(0, count($dirs) - $keep)) as $old) {
      $this->cleanupDir($old);
    }
  }

  /**
   * Apply the new files safely.
   */
  public function applyUpdate(string $sourceDir, string $targetDir, array $exclude): void
  {
    $iterator = $this->getFilteredIterator($sourceDir, $exclude);
    $sourceLen = strlen(str_replace('\\', '/', realpath($sourceDir) ?: $sourceDir));
    $isWindows = (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN');
    $this->createdFiles = [];

    foreach ($iterator as $item) {
      $itemPath = str_replace('\\', '/', $item->getPathname());
      $relPath = ltrim(substr($itemPath, $sourceLen), '/');
      $target = $targetDir . '/' . $relPath;

      if ($item->isDir()) {
        if (!is_dir($target)) @mkdir($target, 0775, true);
      } else {
        $sourceFile = $item->getRealPath() ?: $item->getPathname();

        if (file_exists($target)) {
          if ($isWindows) {
            // Windows Lock Bypass
            $tempOld = $target . '.' . uniqid() . '.grind-del';
            if (@rename($target, $tempOld)) {
              if (!@copy($sourceFile, $target)) {
                @rename($tempOld, $target);
                throw new Exception("Failed to write: " . $relPath);
              }
            } else {
              if (!@copy($sourceFile, $target)) throw new Exception("Failed to overwrite: " . $relPath);
            }
          } else {
            // More atomic update: copy to temp file then rename.
            // This avoids a small window where the file is missing between unlink and copy.
            $tempNew = $target . '.' . uniqid() . '.grind-new';
            if (@copy($sourceFile, $tempNew)) {
              if (!@rename($tempNew, $target)) {
                @unlink($tempNew); // cleanup
                throw new Exception("Failed to rename new file over old: " . $relPath);
              }
            } else {
              @unlink($tempNew); // cleanup
              throw new Exception("Failed to copy new file: " . $relPath);
            }
          }
        } else {
          if (!@copy($sourceFile, $target)) throw new Exception("Failed to write: " . $relPath);
          $this->createdFiles[] = $relPath;
        }
      }
    }
  }

  /**
   * Rollback applied changes from backup.
   */
  public function rollback(string $backupDir, string $targetDir): void
  {
    $failed = [];

    // Remove files the failed update added
    foreach ($this->createdFiles as $relPath) {
      $target = $targetDir . '/' . $relPath;
      if (is_file($target) && !@unlink($target)) $failed[] = $relPath;
    }
    $this->createdFiles = [];

    if (!is_dir($backupDir)) {
      if ($failed) throw new Exception("Failed to restore: " . implode(', ', $failed));
      return;
    }
    $iterator = new RecursiveIteratorIterator(
      new RecursiveDirectoryIterator($backupDir, RecursiveDirectoryIterator::SKIP_DOTS),
      RecursiveIteratorIterator::SELF_FIRST
    );
    $backupLen = strlen(str_replace('\\', '/', realpath($backupDir) ?: $backupDir));

    foreach ($iterator as $item) {
      if ($item->isDir()) continue;
      $itemPath = str_replace('\\', '/', $item->getPathname());
      $relPath = ltrim(substr($itemPath, $backupLen), '/');
      $target = $targetDir . '/' . $relPath;

      // Restore old file over the failed new one
      if (is_file($target) && hash_file('sha256', $target) === hash_file('sha256', $item->getPathname())) continue;
      if (is_file($target)) @unlink($target);
      if (!@copy($item->getPathname(), $target)) $failed[] = $relPath;
    }

    if ($failed) {
      throw new Exception("Failed to restore: " . implode(', ', array_slice($failed, 0, 20)) . (count($failed) > 20 ? ' ...' : ''));
    }
  }

  /**
   * Generate Filtered Iterator based on excludes.
   */
  private function getFilteredIterator(string $dir, array $exclude): RecursiveIteratorIterator
  {
    $realDir = realpath($dir) ?: $dir;
    $exclude = array_map(function ($p) {
      return str_replace('\\', '/', trim($p, '/\\'));
    }, $exclude);

    $filter = new RecursiveCallbackFilterIterator(
      new RecursiveDirectoryIterator($realDir, RecursiveDirectoryIterator::SKIP_DOTS),
      function ($current, $key, $iterator) use ($exclude, $realDir) {
        if ($current->isLink()) return false;
        $itemPath = str_replace('\\', '/', $current->getPathname());
        $srcPath = str_replace('\\', '/', $realDir);
        $subPath = ltrim(substr($itemPath, strlen($srcPath)), '/');

        foreach ($exclude as $ex) {
          if ($subPath === $ex || str_starts_with($subPath, $ex . '/')) return false;
          // Only apply global filename matching if the exclude rule contains a wildcard
          if (strpbrk($ex, '*?') !== false) {
            if (fnmatch($ex, $current->getFilename()) || fnmatch($ex, $subPath)) return false;
          }
        }
        return true;
      }
    );
    return new RecursiveIteratorIterator($filter, RecursiveIteratorIterator::SELF_FIRST);
  }

  public function cleanupDir(string $dir): void
  {
    if (!is_dir($dir)) return;
    $files = new RecursiveIteratorIterator(
      new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
      RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($files as $fileInfo) {
      $path = $fileInfo->getPathname();
      $fileInfo->isDir() ? @rmdir($path) : @unlink($path);
    }
    @rmdir($dir);
  }

  public function cleanupWindowsLockedFiles(string $dir): void
  {
    try {
      $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
      foreach ($iterator as $file) {
        if ($file->isFile() && str_ends_with($file->getFilename(), '.grind-del')) {
          @unlink($file->getRealPath());
        }
      }
    } catch (Exception $e) {
    }
  }
}
