<?php
/**
 * Production workers · bank account request letter (ported from the reference build's production letter, generalised):
 * a print view only — nothing is stored, no table. Filled from the worker's own record (name, father's / husband's name,
 * gender, department as the designation, joining date, mobile) and the organisation's settings; the bank comes from the
 * list HR keeps in Production settings (`banks`: "Bank | branch line") or is typed. Every part is editable on the page
 * before printing (the address is typed there). The wording is the built-in English text, or HR's own (setting
 * `letter`, any language) with the same {placeholders}. Letterhead: "without" leaves the top and bottom bands blank for
 * pre-printed letterhead paper; "with" prints the organisation's logo, name and address for plain paper.
 */
declare(strict_types=1);

const PRD_LETTER_DEFAULT = "To,\nThe Branch Manager,\n{bank}\n{bank_branch}\n\nDate: {date}\n\nSubject: Request to open a salary account for {title} {name}\n\n"
    . "Dear Sir / Madam,\n\nThis is to certify that {title} {name}, {rel} {guardian}, works with {org} in our {department} department since {doj}.\n\n"
    . "We request you to open a savings account in {his} name. The account will be used to credit {his} salary, which we pay by bank transfer.\n\n"
    . "{He} lives at: {address}\nMobile: {mobile}\n\nKindly do the needful.\n\nYours faithfully,\nFor {org}\n\n\n\nAuthorised signatory\n\n\n{name}\n(Employee's signature)";

/** Words from gender: title, relation, He/She, his/her. Unknown gender keeps both for the person to pick on the page. Pure. */
function prd_letter_words(string $gender): array {
    return match (strtolower(trim($gender))) {
        'male' => ['title' => 'Mr.', 'rel' => 'S/o', 'He' => 'He', 'his' => 'his'],
        'female' => ['title' => 'Ms.', 'rel' => 'D/o or W/o', 'He' => 'She', 'his' => 'her'],
        default => ['title' => 'Mr. / Ms.', 'rel' => 'S/o / D/o / W/o', 'He' => 'He / She', 'his' => 'his / her'],
    };
}

/** "Bank name | branch line" per line → [[name, branch]]. Pure. */
function prd_banks_parse($v): array {
    $o = [];
    foreach (is_array($v) ? $v : preg_split('/\R/', (string)$v) as $l) {
        $p = array_map('trim', explode('|', (string)$l, 2));
        if ($p[0] === '') continue;
        $o[] = [mb_substr($p[0], 0, 80), mb_substr($p[1] ?? '', 0, 120)];
        if (count($o) >= 30) break;
    }
    return $o;
}

/** The letter's text with {placeholders} filled (unknown placeholders stay as typed). Pure; escape when drawing. */
function prd_letter_text(string $tpl, array $vars): string {
    return preg_replace_callback('/\{([A-Za-z_]+)\}/', fn($m) => array_key_exists($m[1], $vars) ? (string)$vars[$m[1]] : $m[0], $tpl === '' ? PRD_LETTER_DEFAULT : $tpl);
}

/** Values for one worker. Pure (dates passed in). */
function prd_letter_vars(array $w, array $bank, string $org, string $today, string $address = ''): array {
    $wd = prd_letter_words((string)($w['gender'] ?? ''));
    $doj = !empty($w['doj']) ? date('j F Y', strtotime((string)$w['doj'])) : '[joining date]';
    return ['name' => (string)$w['name'], 'guardian' => (string)($w['guardian'] ?? '') !== '' ? (string)$w['guardian'] : '[father\'s / husband\'s name]',
        'department' => (string)($w['dept'] ?? '') !== '' ? (string)$w['dept'] : '[department]', 'doj' => $doj, 'mobile' => (string)($w['mobile'] ?? '') !== '' ? (string)$w['mobile'] : '[mobile]',
        'org' => $org, 'date' => date('j F Y', strtotime($today)), 'bank' => $bank[0] !== '' ? $bank[0] : '[bank name]', 'bank_branch' => $bank[1] !== '' ? $bank[1] : '[branch, city]',
        'address' => $address !== '' ? $address : '[address]', 'code' => (string)($w['code'] ?? '')] + $wd;
}
