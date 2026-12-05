<?php
declare(strict_types=1);
define('READ', 1);
define('UPDATE', 2);
function __($message, $domain = null) { return $message; }
final class Session {
    public static int $id = 1;
    public static int $entity = 0;
    public static bool $all = true;
    public static bool $config = true;
    public static bool $edit = false;
    public static function getLoginUserID() { return self::$id; }
    public static function getActiveEntity() { return self::$entity; }
    public static function canViewAllEntities() { return self::$all; }
    public static function haveRight($module, $right) {
        return $module === 'config' ? self::$config : ($right === READ || self::$edit);
    }
}
require __DIR__ . '/../src/Access.php';
require __DIR__ . '/../src/QueryRunner.php';
require __DIR__ . '/../src/SafeDisplay.php';
use GlpiPlugin\Advanceddashboard\Access;
use GlpiPlugin\Advanceddashboard\QueryRunner;
function expect(bool $value, string $message): void {
    if (!$value) { throw new RuntimeException($message); }
}
expect(Access::read() && !Access::edit(), 'read-only profile');
Session::$edit = true;
expect(Access::edit(), 'editor');
Session::$all = false;
expect(!Access::read(), 'restricted entities denied');
Session::$all = true;
Session::$entity = 1;
expect(!Access::read(), 'non-root denied');
Session::$entity = 0;
Session::$config = false;
expect(!Access::read(), 'non-admin denied');
Session::$config = true;
Session::$id = 0;
expect(!Access::read(), 'anonymous denied');
Session::$id = 1;
$_SESSION = [];
$token = Access::csrfToken();
expect(Access::csrfValid($token) && !Access::csrfValid('wrong') && !Access::csrfValid(null), 'CSRF');
expect(QueryRunner::sanitizeSql('SELECT 1;') === 'SELECT 1', 'normal SQL');
foreach (['UPDATE t SET x=1','SELECT 1; SELECT 2','SELECT 1 -- comment','SELECT 1 INTO OUTFILE "/tmp/test"','SELECT SLEEP(1)','SELECT 1 FOR UPDATE'] as $sql) {
    $rejected = false;
    try { QueryRunner::sanitizeSql($sql); } catch (RuntimeException) { $rejected = true; }
    expect($rejected, 'unsafe SQL must be rejected');
}
$display = \GlpiPlugin\Advanceddashboard\SafeDisplay::class;
expect($display::localUrl('/front/computer.form.php?id=1') === '/front/computer.form.php?id=1', 'local link');
foreach (['javascript:alert(1)', '//evil.example', 'https://evil.example', "/\\evil.example", "/foo\nbar", '/foo%0abar'] as $url) {
    expect($display::localUrl($url) === '', 'unsafe link');
}
expect(!str_contains($display::chartText('<img src=x onerror=alert(1)>'), '<'), 'chart HTML delimiters');
echo "Security smoke tests passed\n";
