<?php
// Documents before the offer (lib/cand_docs.php) — synthetic data only.
require_once WN_ROOT . '/lib/cand_docs.php';
$in = cd_items('IN'); $xx = cd_items('XX');
t('CD01 labels follow the country pack, never a number asked for the national ID', $in['tax_id'][0] === 'PAN card' && $in['id_front'][0] === 'Aadhaar card — front' && $xx['tax_id'][0] === 'Tax ID card' && $xx['id_back'][0] === 'National ID card — back' && array_keys($in) === CD_KEYS);
t('CD02 picked items keep the fixed order; none / unknown = the default', cd_items_clean(['pan', 'certs', 'slips'], ['bank']) === ['slips', 'certs'] && cd_items_clean([], ['bank', 'slips']) === ['slips', 'bank'] && cd_items_clean('x', []) === CD_KEYS);
$st = ['slips' => ['state' => 'na', 'files' => []], 'bank' => ['state' => 'sent', 'files' => [1]], 'tax_id' => ['state' => 'redo', 'files' => [1]], 'certs' => ['state' => '', 'files' => []], 'edu_grad' => ['state' => '', 'files' => []]];
$m = cd_missing($st, false, $xx);
t('CD03 send to HR needs required files, a redo again and the bank details; optional items never block', in_array('Tax ID card', $m, true) && in_array('Bank details', $m, true) && in_array('Graduation — degree and marksheets', $m, true) && !in_array('Other certifications', $m, true) && !in_array('Salary slips — last 3 months', $m, true));
$p = cd_progress(['slips' => ['state' => 'verified'], 'certs' => ['state' => 'na'], 'pan' => ['state' => 'sent']] + [], ['slips' => $xx['slips'], 'certs' => $xx['certs'], 'pan' => $xx['tax_id']]);
t('CD04 progress counts verified and does-not-apply; all only when every required one is done', $p['ok'] === 2 && $p['total'] === 3 && !$p['all']
  && cd_progress(['slips' => ['state' => 'verified'], 'certs' => ['state' => '']], ['slips' => $xx['slips'], 'certs' => $xx['certs']])['all']);
[$b, $e] = cd_bank_check(['bank_holder' => 'TEST – Asha', 'bank_name' => 'TEST Bank', 'bank_acct' => '1234 5678 9012', 'bank_acct2' => '123456789012', 'bank_code' => 'zz-1234'], 'XX');
[, $e2] = cd_bank_check(['bank_holder' => 'A', 'bank_name' => 'B', 'bank_acct' => '123456789012', 'bank_acct2' => '123456789013', 'bank_code' => 'ZZ-1234'], 'XX');
[, $e3] = cd_bank_check(['bank_holder' => 'A', 'bank_name' => 'B', 'bank_acct' => '123456789012', 'bank_acct2' => '123456789012', 'bank_code' => 'Z!'], 'XX');
t('CD05 bank details: account typed twice, code format from the country', $e === '' && $b['bank_acct'] === '123456789012' && $b['bank_code'] === 'ZZ1234' && $e2 === 'The two account numbers do not match.' && $e3 !== '');
t('CD06 the hint is masked, never the full account', str_contains(cd_bank_hint($b), 'XXXXXXXX9012') && !str_contains(cd_bank_hint($b), '12345678'));
$state = ['bank' => ['state' => 'verified', 'files' => [['id' => 5, 'size' => 10, 'name' => 'a.pdf']]], 'id_front' => ['state' => 'verified', 'files' => [['id' => 6, 'size' => 10, 'name' => 'b.jpg'], ['id' => 7, 'size' => 99999999, 'name' => 'big.pdf']]], 'slips' => ['state' => 'sent', 'files' => [['id' => 8, 'size' => 10, 'name' => 'c.pdf']]]];
[$todo, $big] = cd_kyc_plan($state, [5], 5 * 1024 * 1024);
t('CD07 only verified files go to KYC, each once, mapped to KYC kinds; too big ones are named', $todo === [[6, 'national_id']] && $big === ['big.pdf'] && isset(KYC_DOCS['payslip']) && !array_diff(CD_TO_KYC, array_keys(KYC_DOCS)));
$msg = cd_message('TEST – Asha Rao', 'Engineer', 'TEST Co', 'https://example.com/x', $xx, ['slips', 'certs'], '2027-01-05', 'Thanks');
t('CD08 the message names the documents, the date and the link, never anything else', str_contains($msg, 'Dear TEST') && str_contains($msg, 'Other certifications (if any)') && str_contains($msg, '5 Jan 2027') && str_contains($msg, 'https://example.com/x'));
[$s, $se] = cand_settings_check(['manage_roles' => ['SUPERADMIN'], 'doc_items' => ['pan', 'bank'], 'doc_file_mb' => '99'], ['SUPERADMIN' => 'x']);
[, $se2] = cand_settings_check(['manage_roles' => ['SUPERADMIN'], 'doc_form' => '1'], ['SUPERADMIN' => 'x']);
t('CD09 settings: default list from known keys, file size capped, at least one document', !$se && $s['doc_items'] === ['bank'] && $s['doc_file_mb'] === 20 && $se2 && CD_KEYS === CAND_DEFAULTS['doc_items']);
