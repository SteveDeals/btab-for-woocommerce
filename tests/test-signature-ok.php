<?php
/**
 * Tests for Btab_WC_Events::signature_ok, the gate on the public webhook route.
 *
 * No WordPress and no PHPUnit needed: this file defines the two WordPress
 * constants the class file reads at load time, then checks the method directly.
 * Run it with any PHP 7.4+:
 *
 *     php tests/test-signature-ok.php
 *
 * It prints one line per case and exits 1 if any case fails.
 *
 * ── WHY THE TWO-v1 CASES ────────────────────────────────────────────────────
 * btab signs as `t=<unix>, v1=<hex HMAC-SHA256(secret, "<t>.<raw body>")>`.
 * While a secret is being rotated a header can carry two v1 values, the old
 * and the new. A delivery is genuine if ANY of them matches, wherever it sits
 * in the header. Keeping only the last v1 refuses a good delivery whose
 * matching signature comes first.
 *
 * tests/ is left out of the shop zip by .github/workflows/release.yml.
 *
 * @package btab-woocommerce
 */

define('ABSPATH', __DIR__ . '/');
if (!defined('DAY_IN_SECONDS')) {
    define('DAY_IN_SECONDS', 86400);
}
require __DIR__ . '/../includes/class-btab-events.php';

$secret = 'whsec_test_secret';
$raw = '{"id":"evt_1","type":"product.updated","data":{"product_id":42}}';
$now = time();
$sign = function ($t, $key) use ($raw) {
    return hash_hmac('sha256', $t . '.' . $raw, $key);
};
$right = $sign($now, $secret);
$wrong = $sign($now, 'some_other_secret');
$wrong2 = $sign($now, 'a_third_secret');
$stale = $now - Btab_WC_Events::TOLERANCE - 60;

$cases = array(
    // name => array(header, expected result)
    'single right v1 passes'                 => array("t=$now, v1=$right", true),
    'right v1 first, wrong v1 second passes' => array("t=$now, v1=$right, v1=$wrong", true),
    'wrong v1 first, right v1 second passes' => array("t=$now, v1=$wrong, v1=$right", true),
    'two wrong v1 values fail'               => array("t=$now, v1=$wrong, v1=$wrong2", false),
    'stale t fails even with a right v1'     => array("t=$stale, v1=" . $sign($stale, $secret), false),
    'no v1 at all fails'                     => array("t=$now", false),
    'empty v1 fails'                         => array("t=$now, v1=", false),
    'non-digit t fails'                      => array("t=1e9, v1=$right", false),
    'empty header fails'                     => array('', false),
);

$failed = 0;
foreach ($cases as $name => $case) {
    list($header, $want) = $case;
    $got = Btab_WC_Events::signature_ok($secret, $raw, $header);
    $ok = ($got === $want);
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . ($ok ? '' : ' (wanted ' . var_export($want, true) . ', got ' . var_export($got, true) . ')') . "\n";
    if (!$ok) {
        $failed++;
    }
}
// An empty secret never verifies anything.
$got = Btab_WC_Events::signature_ok('', $raw, "t=$now, v1=" . hash_hmac('sha256', $now . '.' . $raw, ''));
echo ($got === false ? 'ok   ' : 'FAIL ') . "empty secret fails\n";
if ($got !== false) {
    $failed++;
}

echo $failed === 0 ? "all passed\n" : "$failed failed\n";
exit($failed === 0 ? 0 : 1);
