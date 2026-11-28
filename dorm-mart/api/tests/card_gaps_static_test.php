<?php
// Card gaps: static guards for #139/#126/#132 — no DB required.
$fail = 0;
function check($label, $cond) { global $fail; echo ($cond ? "PASS" : "FAIL") . ": $label\n"; if (!$cond) $fail = 1; }
$edit = file_get_contents(__DIR__ . '/../../api/chat/edit_last_message.php');
$del = file_get_contents(__DIR__ . '/../../api/chat/delete_message.php');
check('139 empty refused', strpos($edit, 'Message cannot be empty') !== false);
check('139 500 refused', strpos($edit, 'Message cannot exceed 500 characters') !== false);
check('139 latest-only', strpos($edit, 'Only your last sent message can be edited') !== false);
check('139 reported locked', strpos($edit, "can't be edited until a moderator reviews it") !== false);
check('126 missing id wording', strpos($del, "message ID doesn't exist") !== false);
check('126 already deleted', strpos($del, 'Message already deleted') !== false);
check('126 latest-only', strpos($del, 'Only your last sent message can be deleted') !== false);
$listing = file_get_contents(__DIR__ . '/../../src/pages/ItemForms/components/ListingForm.jsx');
check('132 25MB listing video', strpos($listing, '25 MB') !== false);
check('132 photo required', strpos($listing, 'At least one photo is required') !== false);
exit($fail ? 1 : 0);
