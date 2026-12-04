<?php
/** Printable copy of a contract (Print → Save as PDF). Owners and Finance. */
require dirname(__DIR__) . '/includes/bootstrap.php';

require_login(['owner', 'finance']);
$k = find_contract((int)($_GET['id'] ?? 0));
if (!$k) {
    http_response_code(404);
    exit('Contract not found.');
}
contract_document_page($k);
