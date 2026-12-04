<?php
/**
 * Contracts: write a contract (or load a template), create a signing link,
 * the creator signs by drawing or typing their signature.
 *
 * Statuses: draft → sent → viewed → signed   (or void at any point before signing)
 * When a contract is sent, its text is frozen (rendered_body) and fingerprinted
 * (body_hash, SHA-256) so the signed copy can be shown to be unchanged.
 */

const CONTRACT_STATES = [
    'draft'  => ['Draft', 'badge-gray'],
    'sent'   => ['Sent', 'badge-blue'],
    'viewed' => ['Opened', 'badge-amber'],
    'signed' => ['Signed', 'badge-green'],
    'void'   => ['Cancelled', 'badge-gray'],
];

/** Placeholders you can use in contract text, e.g. {{legal_name}}. */
const CONTRACT_PLACEHOLDERS = [
    'name'       => 'Creator name',
    'legal_name' => 'Legal name',
    'email'      => 'Email',
    'discord'    => 'Discord',
    'country'    => 'Country',
    'date'       => "Today's date",
    'company'    => 'Company name',
];

function can_manage_contracts(): bool
{
    return is_role('owner', 'finance');
}

function contract_state_badge(string $status): string
{
    [$label, $cls] = CONTRACT_STATES[$status] ?? [$status, 'badge-gray'];
    return '<span class="badge ' . $cls . '">' . e($label) . '</span>';
}

function find_contract(int $id): ?array
{
    return q_one('SELECT k.*, c.full_name AS creator_name, u.name AS created_by_name FROM contracts k
                  LEFT JOIN creators c ON c.id = k.creator_id LEFT JOIN users u ON u.id = k.created_by
                  WHERE k.id = ?', [$id]);
}

function find_contract_by_token(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    return q_one('SELECT * FROM contracts WHERE token = ?', [$token]);
}

function contract_link(array $k): string
{
    return full_url('sign.php?c=' . $k['token']);
}

/** Values for the placeholders, from the creator's profile (or the typed-in recipient). */
function contract_vars(?array $creator, string $recipientName = '', string $recipientEmail = ''): array
{
    $legal = '';
    if ($creator) {
        foreach (creator_answers($creator) as $a) {
            if ($a['type'] !== 'file' && ($a['key'] === 'legal_name' || stripos($a['label'], 'legal name') !== false)) {
                $legal = trim(display_answer($a['value']));
                break;
            }
        }
    }
    $name = $recipientName !== '' ? $recipientName : (string)($creator['full_name'] ?? '');
    return [
        'name'       => $name,
        'legal_name' => $legal !== '' ? $legal : $name,
        'email'      => $recipientEmail !== '' ? $recipientEmail : (string)($creator['email'] ?? ''),
        'discord'    => (string)($creator['discord'] ?? ''),
        'country'    => (string)($creator['country'] ?? ''),
        'date'       => date('j F Y'),
        'company'    => (string)cfg('site_name'),
    ];
}

/** Replaces {{placeholders}}. Returns [text, list of placeholders that had no value]. */
function fill_placeholders(string $text, array $vars): array
{
    $missing = [];
    $out = preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/i', function ($m) use ($vars, &$missing) {
        $k = strtolower($m[1]);
        if (isset($vars[$k]) && trim((string)$vars[$k]) !== '') {
            return $vars[$k];
        }
        $missing[$k] = true;
        return $m[0];
    }, $text);
    return [$out, array_keys($missing)];
}

/**
 * Very small, safe formatter for contract text:
 *   # Heading   ## Sub-heading   - bullet   **bold**   blank line = new paragraph
 */
function render_contract_html(string $text): string
{
    $html = '';
    $para = [];
    $inList = false;
    $inline = function (string $s): string {
        $s = e($s);
        $s = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $s);
        return preg_replace('/\{\{\s*([a-z_]+)\s*\}\}/i', '<mark>{{$1}}</mark>', $s);
    };
    $flush = function () use (&$para, &$html) {
        if ($para) {
            $html .= '<p>' . implode('<br>', $para) . '</p>';
            $para = [];
        }
    };
    $close = function () use (&$inList, &$html) {
        if ($inList) {
            $html .= '</ul>';
            $inList = false;
        }
    };
    foreach (preg_split('/\r?\n/', $text) as $line) {
        $t = trim($line);
        if ($t === '') {
            $flush(); $close();
        } elseif (strpos($t, '## ') === 0) {
            $flush(); $close();
            $html .= '<h3>' . $inline(substr($t, 3)) . '</h3>';
        } elseif (strpos($t, '# ') === 0) {
            $flush(); $close();
            $html .= '<h2>' . $inline(substr($t, 2)) . '</h2>';
        } elseif (preg_match('/^[-*•]\s+(.*)$/u', $t, $m)) {
            $flush();
            if (!$inList) { $html .= '<ul>'; $inList = true; }
            $html .= '<li>' . $inline($m[1]) . '</li>';
        } else {
            $close();
            $para[] = $inline($t);
        }
    }
    $flush(); $close();
    return $html;
}

/** Keeps creators.contract_status in step with their contracts. */
function sync_creator_contract_status(?int $creatorId): void
{
    if (!$creatorId) {
        return;
    }
    $states = q('SELECT status FROM contracts WHERE creator_id = ?', [$creatorId])->fetchAll(PDO::FETCH_COLUMN);
    if (in_array('signed', $states, true)) {
        $s = 'signed';
    } elseif (array_intersect(['sent', 'viewed'], $states)) {
        $s = 'sent';
    } else {
        return; // nothing from here; keep whatever the team set by hand (e.g. DocuSign)
    }
    q('UPDATE creators SET contract_status = ?, updated_at = ? WHERE id = ?', [$s, now(), $creatorId]);
}

function signature_html(array $k): string
{
    if ($k['signature_type'] === 'draw' && strpos((string)$k['signature_data'], 'data:image/png;base64,') === 0) {
        return '<img class="sig-img" src="' . e($k['signature_data']) . '" alt="Signature of ' . e($k['signer_name']) . '">';
    }
    if ($k['signature_type'] === 'type') {
        return '<span class="sig-typed">' . e($k['signature_data']) . '</span>';
    }
    return '';
}

/**
 * A clean, printable (white paper) page of the contract with the signature
 * and an audit trail. Used by the admin and by the creator's "download a copy".
 */
function contract_document_page(array $k): void
{
    $signed = $k['status'] === 'signed';
    $body = $k['rendered_body'] ?? $k['body'];
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($k['title']) ?><?= $signed ? ' (signed)' : '' ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Unbounded:wght@600;700&family=Caveat:wght@600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('css/document.css')) ?>">
</head>
<body>
<div class="doc-actions no-print">
  <button type="button" onclick="window.print()">Print / Save as PDF</button>
</div>
<main class="paper">
  <header class="paper-head">
    <div class="paper-brand"><img src="<?= e(asset('img/logo.webp')) ?>" alt=""><span><?= e(strtoupper((string)cfg('site_name'))) ?></span></div>
    <div class="paper-meta">
      Contract #<?= (int)$k['id'] ?><br>
      <?= $signed ? 'Signed ' . e(fmt_date($k['signed_at'], 'j M Y, H:i')) : e(CONTRACT_STATES[$k['status']][0] ?? $k['status']) ?>
    </div>
  </header>
  <h1 class="paper-title"><?= e($k['title']) ?></h1>
  <article class="paper-body"><?= render_contract_html((string)$body) ?></article>

  <section class="paper-sign">
    <div class="sig-box">
      <?php if ($signed): ?>
        <?= signature_html($k) ?>
      <?php else: ?>
        <span class="sig-empty">Not signed yet</span>
      <?php endif; ?>
    </div>
    <div class="sig-under">
      <strong><?= e($k['signer_name'] ?: ($k['recipient_name'] ?: 'Signer')) ?></strong>
      <span><?= $signed ? 'Signed electronically on ' . e(fmt_date($k['signed_at'], 'j F Y \a\t H:i')) : '' ?></span>
    </div>
  </section>

  <?php if ($signed): ?>
  <section class="audit">
    <h2>Signing record</h2>
    <table>
      <tr><td>Contract</td><td>#<?= (int)$k['id'] ?> — <?= e($k['title']) ?></td></tr>
      <tr><td>Sent</td><td><?= e(fmt_date($k['sent_at'], 'j M Y, H:i')) ?></td></tr>
      <tr><td>First opened</td><td><?= e(fmt_date($k['viewed_at'], 'j M Y, H:i')) ?></td></tr>
      <tr><td>Signed</td><td><?= e(fmt_date($k['signed_at'], 'j M Y, H:i:s')) ?> (<?= e(date_default_timezone_get()) ?>)</td></tr>
      <tr><td>Signed by</td><td><?= e($k['signer_name']) ?> — <?= $k['signature_type'] === 'draw' ? 'drawn signature' : 'typed signature' ?></td></tr>
      <tr><td>IP address</td><td><?= e($k['signer_ip']) ?></td></tr>
      <tr><td>Device</td><td><?= e(mb_substr((string)$k['signer_agent'], 0, 140)) ?></td></tr>
      <tr><td>Document fingerprint</td><td class="mono">SHA-256 <?= e($k['body_hash']) ?></td></tr>
    </table>
  </section>
  <?php endif; ?>
</main>
</body>
</html>
<?php
}
