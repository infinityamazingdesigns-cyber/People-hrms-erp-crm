<?php
/* Inbox → WhatsApp chat screen (lib/inbox_wa.php, assets/inbox-wa.js) — no database, outside calls faked. */
require_once WN_ROOT . '/lib/inbox_wa.php';
$lib = (string)file_get_contents(WN_ROOT . '/lib/inbox_wa.php');
$page = (string)file_get_contents(WN_ROOT . '/modules/inbox/index.php');
$js = (string)file_get_contents(WN_ROOT . '/assets/inbox-wa.js');
t('IBW01 media: Meta id, type and a tidy file name kept — never the file', ib_wa_media(['type' => 'document', 'document' => ['id' => 'TST123', 'mime_type' => 'application/pdf; q', 'filename' => '../a/b.pdf']]) === ['TST123', 'application/pdf', '.. a b.pdf']
    && ib_wa_media(['type' => 'text', 'text' => ['body' => 'x']]) === ['', '', ''] && ib_wa_media(['type' => 'image', 'image' => ['id' => 'bad id!']])[0] === ''
    && str_contains((string)file_get_contents(WN_ROOT . '/db/migrations/0068_inbox_wa_web.sql'), 'media_id') && !preg_match('/BLOB/i', (string)file_get_contents(WN_ROOT . '/db/migrations/0068_inbox_wa_web.sql')));
t('IBW02 ticks and the 24-hour countdown', ib_wa_tick(['dir' => 'out', 'status' => 'read']) === 'read' && ib_wa_tick(['dir' => 'out', 'status' => '']) === 'sent' && ib_wa_tick(['dir' => 'in', 'status' => 'read']) === ''
    && ib_wa_left([['dir' => 'in', 'ts' => 1000]], 1000 + 3600) === 82800 && ib_wa_left([['dir' => 'in', 'ts' => 1000]], 1000 + 90000) === 0 && ib_wa_left([], 5) === 0);
$v = ib_wa_view(['id' => 7, 'mid' => 'wamid.TST', 'dir' => 'out', 'src' => 'site', 'type' => 'text', 'body' => 'hi', 'media_id' => 'TST1', 'mime' => 'image/png', 'fname' => '', 'ts' => 5, 'status' => 'delivered', 'by_user' => 3]);
t('IBW03 the browser never gets Meta ids or who sent it', !isset($v['mid']) && !isset($v['media_id']) && !isset($v['by_user']) && $v['media'] === true && $v['tick'] === 'delivered');
t('IBW04 only safe types open in the page; the rest download, sandboxed', ib_wa_inline('image/jpeg') && ib_wa_inline('application/pdf') && !ib_wa_inline('text/html') && !ib_wa_inline('image/svg+xml')
    && str_contains($page, "sandbox\");") && str_contains($page, "'application/octet-stream'") && str_contains($page, 'X-Content-Type-Options: nosniff'));
$tp = ib_wa_tpl_parse(['data' => [
    ['name' => 'tst_hello', 'language' => 'en', 'status' => 'APPROVED', 'category' => 'UTILITY', 'components' => [['type' => 'HEADER', 'format' => 'TEXT', 'text' => 'TEST Co'], ['type' => 'BODY', 'text' => 'Hi {{1}}, your order {{2}} is ready.']]],
    ['name' => 'tst_pic', 'language' => 'en', 'status' => 'APPROVED', 'components' => [['type' => 'HEADER', 'format' => 'IMAGE'], ['type' => 'BODY', 'text' => 'x']]],
    ['name' => 'tst_wait', 'language' => 'en', 'status' => 'PENDING', 'components' => [['type' => 'BODY', 'text' => 'x']]],
    ['name' => 'tst_link', 'language' => 'en', 'status' => 'APPROVED', 'components' => [['type' => 'BODY', 'text' => 'y'], ['type' => 'BUTTONS', 'buttons' => [['type' => 'URL', 'url' => 'https://example.com/{{1}}']]]]]]]);
t('IBW05 templates: approved only, no picture headers or variable links, variables counted', count($tp) === 1 && $tp[0]['name'] === 'tst_hello' && $tp[0]['vars'] === 2 && $tp[0]['head'] === 'TEST Co');
t('IBW06 template values: all needed, no new lines, filled into the preview text',
    ib_wa_tpl_fill($tp[0], ['TEST Asha', 'A1'])[0] === "TEST Co\nHi TEST Asha, your order A1 is ready." && ib_wa_tpl_fill($tp[0], ['TEST Asha'])[2] !== '' && ib_wa_tpl_fill($tp[0], ["a\nb", 'x'])[2] !== '' && ib_wa_tpl_fill($tp[0], ['a    b', 'x'])[2] !== '');
t('IBW07 quick replies: tidy shortcut, text needed', ib_wa_quick_check(' /Thanks ', 'TEST ok') === ['thanks', 'TEST ok', ''] && ib_wa_quick_check('a b', 'x')[2] !== '' && ib_wa_quick_check('ok', '')[2] !== ''
    && str_contains($lib, 'WHERE uid = ? AND active = 1') && str_contains($lib, 'UPDATE ib_wa_quick SET active = 0'));
t('IBW08 who-is-this only from records the login may open', ib_wa_key('+1 202 555 0199') === '2025550199' && ib_wa_key('123') === ''
    && str_contains($lib, "module_allowed(\$u, 'employees')") && str_contains($lib, 'emp_in_scope($u, $e)') && str_contains($lib, "module_allowed(\$u, 'crm')") && str_contains($lib, 'crm_can($u, $c)') && str_contains($lib, "module_allowed(\$u, 'recruitment')"));
$calls = []; $fake = function ($m, $url, $h = [], $b = null) use (&$calls) { $calls[] = [$m, $url, $b]; return ['code' => 200, 'body' => '{"success":true}', 'err' => '']; };
t('IBW09 read receipts and template sends are refused on a staging copy; nothing deleted', str_contains($lib, 'if (is_stage()) return false;') && str_contains($lib, "ib_no_stage();\n    \$peer = ib_wa_num(\$peer); if (\$peer === '') throw new RuntimeException('No number');")
    && !preg_match('/\bDELETE\s+FROM\b|\bDROP\b|\bTRUNCATE\b/i', $lib));
t('IBW10 the screen draws with textContent only and posts with the CSRF token', !preg_match('/innerHTML\s*=\s*(?!"")[^;]*[a-zA-Z(]/', $js) && str_contains($js, 'f.append("csrf", CSRF)') && str_contains($js, '"X-WN-Ajax": "1"')
    && str_contains($page, "require_once WN_ROOT . '/lib/inbox_wa.php';") && str_contains($lib, "'#^https://[a-z0-9.-]+\\.(fbsbx|facebook|whatsapp)\\.(com|net)/#i'"));
