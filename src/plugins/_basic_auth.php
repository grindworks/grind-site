<?php

/**
 * Plugin Name: Basic Auth
 *
 * Author: GRIND WORKS, Y.K.
 * Version: 1.0.0
 *
 * [English]
 * Adds Basic Authentication to the entire site or specific pages.
 * To enable this, rename this file to "basic_auth.php" (remove the underscore)
 * and set up your users in the $valid_users array.
 * If the correct password is refused, add this line to .htaccess in the site folder:
 * SetEnvIf Authorization "(.+)" HTTP_AUTHORIZATION=$1
 *
 * [Japanese]
 * サイト全体、または特定のページにBasic認証（簡易的なID/パスワード制限）を追加します。
 * 有効にするには、ファイル名の先頭の "_" (アンダースコア) を削除し、
 * $valid_users にユーザー名とパスワードを設定してください。
 * 正しいパスワードでも認証されない場合は、サイトのフォルダの .htaccess に次の行を追加してください。
 * SetEnvIf Authorization "(.+)" HTTP_AUTHORIZATION=$1
 */
if (!defined('GRINDS_APP')) exit;

add_action('grinds_init', function () {
    // 1. Define valid users (Username => Password)
    // 1. 許可するユーザーを定義します（ユーザー名 => パスワード）
    $valid_users = [
        'admin' => 'password123',
        'guest' => 'guest2024',
    ];

    // 2. Set the target scope
    // 2. 認証をかける範囲を設定
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';

    // Example: Apply only to specific pages (e.g., /secret-page/)
    // 例: 特定のページにのみ適用する場合
    // $isTargetPage = str_contains($requestPath, '/secret-page/');

    // By default, apply to the entire site (excluding the admin area).
    // The admin area is detected from the running script, so a public URL such as
    // /category/admin/ is still protected.
    // デフォルトでは、サイト全体（管理画面を除く）に適用します。
    // 管理画面かどうかは実行中のスクリプトで判定するため、/category/admin/ のような公開URLも保護されます
    $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $isTargetPage = !str_contains($scriptName, '/admin/');

    if ($isTargetPage) {
        $user = $_SERVER['PHP_AUTH_USER'] ?? '';
        $pass = $_SERVER['PHP_AUTH_PW'] ?? '';

        // The sample passwords above are public, so they never grant access
        // 上記のサンプルのパスワードは公開されているため、認証には使えません
        $samplePasswords = ['password123', 'guest2024'];

        // 3. Verify credentials (constant-time comparison)
        // 3. 認証情報の確認（定数時間で比較）
        $isValid = is_string($user) && is_string($pass) && $user !== '' && $pass !== ''
            && isset($valid_users[$user]) && is_string($valid_users[$user])
            && !in_array($valid_users[$user], $samplePasswords, true)
            && hash_equals($valid_users[$user], $pass);

        if (!$isValid) {
            // Send authentication headers and stop execution
            // 認証ヘッダーを送信して処理を停止
            header('WWW-Authenticate: Basic realm="Restricted Area"');
            header('HTTP/1.0 401 Unauthorized');
            die('Unauthorized / 認証に失敗しました。正しいIDとパスワードを入力してください。'
                . ' (Site owner: set your own passwords in $valid_users in plugins/basic_auth.php / サイト管理者の方: plugins/basic_auth.php の $valid_users に独自のパスワードを設定してください)');
        }

        // Keep protected pages out of shared caches such as a CDN
        // 保護したページを CDN などの共有キャッシュに残さないようにします
        header_register_callback(function () {
            header('Cache-Control: private, no-store');
        });
    }
});
