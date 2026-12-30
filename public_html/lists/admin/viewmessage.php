<?php

// view prepared message
require_once dirname(__FILE__).'/accesscheck.php';

ob_end_clean();
$id = sprintf('%d', $_GET['id']);
if (!$id) {
    return '';
}

switch (accessLevel('viewmessage')) {
    case 'all':
        $owner_select_and = '';
        break;
    case 'owner':
        $owner_select_and = sprintf(' and owner = %d', $_SESSION['logindetails']['id']);
        break;
    case 'none':
    default:
        $owner_select_and = ' and owner = 0';
        break;
}

$message = Sql_Fetch_Array_Query(sprintf("select * from %s where status = 'prepared' and id = %d %s",
    $tables['message'], $id, $owner_select_and));
if (empty($message['id'])) {
    exit;
}

// The campaign body and footer are admin-supplied HTML rendered as a preview.
// Sandbox the response so any script in it runs in an opaque origin, not in the admin session.
if (!headers_sent()) {
    header('Content-Security-Policy: sandbox');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
}

if ($message['htmlformatted']) {
    $content = stripslashes($message['message']);
} else {
    $content = nl2br(stripslashes($message['message']));
}
if ($message['template']) {
    echo previewTemplate($message['template'], $_SESSION['logindetails']['id'], $content, $message['footer']);
} else {
    echo nl2br($content."\n\n".$message['footer']);
}
exit;
