<?php
declare(strict_types=1);

// Purchase lifecycle over real HTTP endpoints: schedule, confirm, cancel, delete,
// ban, and the review and listing-edit rules that depend on them.
// User 1 sells; 2 and 3 buy; 4 is unrelated (and later a moderator).
require __DIR__ . '/support/integration_harness.php';

function fixture(int $buyer = 2): array {
    global $conn;
    $conn->query("INSERT INTO INVENTORY (title,seller_id,listing_price,price_nego,trades,photos,item_location) VALUES ('Lifecycle desk',1,25,1,1,'[\"/test.jpg\"]','North Campus')");
    $product = (int)$conn->insert_id;
    $response = api($buyer, 'chat/ensure_conversation.php', ['product_id' => $product]);
    if (!ok($response)) throw new RuntimeException('Fixture conversation failed: ' . json_encode($response));
    return [$product, (int)$response['body']['conv_id']];
}
function schedule(int $product, int $conversation): array {
    return api(1, 'scheduled_purchases/create.php', ['inventory_product_id' => $product,
        'conversation_id' => $conversation, 'meeting_at' => gmdate('c', time() + 86400),
        'meet_location' => 'North Campus']);
}
function accepted(int $product, int $conversation): int {
    $result = schedule($product, $conversation);
    if (!ok($result)) throw new RuntimeException('Schedule fixture failed: ' . json_encode($result));
    $id = (int)$result['body']['data']['request_id'];
    $result = api(2, 'scheduled_purchases/respond.php', ['request_id' => $id, 'action' => 'accept']);
    if (!ok($result)) throw new RuntimeException('Acceptance fixture failed: ' . json_encode($result));
    return $id;
}
function confirm(int $product, int $conversation, int $schedule, bool $success = true): array {
    return api(1, 'confirm_purchases/create.php', ['product_id' => $product, 'conversation_id' => $conversation,
        'scheduled_request_id' => $schedule, 'is_successful' => $success, 'final_price' => 25,
        'failure_reason' => $success ? null : 'buyer_no_show']);
}
/** Chat card metadata from a list of messages, keyed by card type. */
function chat_cards(array $messages): array {
    $cards = [];
    foreach ($messages as $message) {
        $card = json_decode((string)($message['metadata'] ?? ''), true) ?: [];
        $cards[$card['type'] ?? ''] = $card;
    }
    return $cards;
}

harness_start('lifecycle', 4);

// Exercise the actual review fixture, including its purchase-history format.
$conn->query("UPDATE user_accounts SET email='testuser@buffalo.edu' WHERE user_id=2");
$conn->query("UPDATE user_accounts SET email='testuserschedulered@buffalo.edu' WHERE user_id=1");
$conn->multi_query(file_get_contents($root . '/data/014_#294_review_test_data.sql'));
do {
    if ($result = $conn->store_result()) $result->free();
    if (!$conn->more_results()) break;
    $conn->next_result();
} while (true);
$notebook = (int)row("SELECT product_id FROM INVENTORY WHERE title='Marble Notebook'")['product_id'];
$review = ['product_id' => $notebook, 'rating' => 4, 'product_rating' => 4, 'review_text' => 'Review fixture test'];
$upload = api_multipart(2, 'reviews/upload_review_video.php',
    ['video' => new CURLFile(__DIR__ . '/fixtures/review-video.webm', 'video/webm', 'review.webm')]);
check(ok($upload) && !empty($upload['body']['video_url']), 'buyer can upload a review video');
$uploadedVideo = $upload['body']['video_url'] ?? null;
harness_on_cleanup(static function () use ($uploadedVideo): void {
    if (!$uploadedVideo) return;
    require_once __DIR__ . '/../helpers/image_upload.php';
    @unlink(data_media_dir('review-images') . '/' . basename($uploadedVideo));
});
$review['video_url'] = '/media/review-images/review_u3_20260930_120000_abcdef123456.webm';
check(api(2, 'reviews/submit_review.php', $review)['status'] === 400, 'buyer cannot attach another user video');
$review['video_url'] = '/media/review-images/review_u2_20260930_120000_abcdef123456.webm';
check(api(2, 'reviews/submit_review.php', $review)['status'] === 400, 'missing review video is rejected');
$review['video_url'] = $uploadedVideo;
check(api(3, 'reviews/submit_review.php', array_replace($review, ['video_url' => null]))['status'] === 403, 'unrelated buyer cannot review the seeded notebook');
check(ok(api(2, 'reviews/submit_review.php', $review)), 'seeded Marble Notebook buyer can submit a review');
check(api(2, 'reviews/get_review.php?product_id=' . $notebook, null)['body']['review']['video_url'] === $uploadedVideo, 'buyer can retrieve review video');
check(api(1, 'reviews/get_product_reviews.php?product_id=' . $notebook, null)['body']['reviews'][0]['video_url'] === $uploadedVideo, 'seller dashboard can retrieve review video');
$range = http_get(harness_guest(), 'media/image.php?url=' . rawurlencode((string)$uploadedVideo), ['Range: bytes=0-15']);
check($range['status'] === 206 && strlen($range['raw']) === 16, 'review video supports byte-range playback');
check(api(2, 'reviews/submit_review.php', $review)['status'] === 409, 'seeded notebook cannot be reviewed twice');
$conn->query("UPDATE user_accounts SET email='lifecycle2@buffalo.edu' WHERE user_id=2");
$conn->query("UPDATE user_accounts SET email='lifecycle1@buffalo.edu' WHERE user_id=1");

[$product, $conversation] = fixture();
$request = accepted($product, $conversation);
$confirmation = confirm($product, $conversation, $request);
check(ok($confirmation), 'seller can confirm an accepted schedule');
$confirmationId = (int)$confirmation['body']['data']['confirm_request_id'];
$confirmCard = chat_cards(api(2, 'chat/fetch_conversation.php?conv_id=' . $conversation, null)['body']['messages'] ?? [])['confirm_request'] ?? [];
check(($confirmCard['confirm_purchase_status'] ?? null) === 'pending' && !isset($confirmCard['buyer_response_at']), 'the confirmation card shows the request as still pending');
check(rejected(api(3, 'confirm_purchases/respond.php', ['confirm_request_id' => $confirmationId, 'action' => 'accept'])), 'unrelated buyer cannot accept confirmation');
check(ok(api(2, 'confirm_purchases/respond.php', ['confirm_request_id' => $confirmationId, 'action' => 'accept'])), 'buyer completes purchase');
check(rejected(api(2, 'confirm_purchases/respond.php', ['confirm_request_id' => $confirmationId, 'action' => 'accept'])), 'repeat confirmation is rejected');
check((int)row("SELECT sold FROM INVENTORY WHERE product_id=$product")['sold'] === 1, 'completion marks listing sold');
$listed = static function (int $user, string $role) use ($request): array {
    foreach (api($user, "scheduled_purchases/list_$role.php", null)['body']['data'] ?? [] as $entry) {
        if ($entry['request_id'] === $request) return $entry;
    }
    return [];
};
$asBuyer = $listed(2, 'buyer');
$asSeller = $listed(1, 'seller');
check(($asBuyer['seller'] ?? null) === ['first_name' => 'Harness', 'last_name' => 'Test'] && $asBuyer['has_completed_confirm'] === true
    && $asBuyer['has_review'] === false && $asBuyer['buyer_user_id'] === 2 && $asBuyer['seller_user_id'] === 1
    && strtotime((string)$asBuyer['meeting_at']) > time(), 'buyer list shows the completed purchase and the seller');
check(($asSeller['buyer'] ?? null) === ['first_name' => 'Harness', 'last_name' => 'Test'] && !array_key_exists('has_review', $asSeller)
    && !array_key_exists('seller', $asSeller) && $asSeller['item'] === ['title' => 'Lifecycle desk', 'photos' => ['/test.jpg'], 'listing_price' => 25]
    && $asSeller['is_trade'] === false && $asSeller['canceled_by'] === null, 'seller list shows the same purchase and the buyer');
check($listed(3, 'buyer') === [] && $listed(2, 'seller') === [], 'a purchase is listed only for its own buyer and seller');
$thread = api(2, 'chat/fetch_conversation.php?conv_id=' . $conversation, null)['body']['messages'] ?? [];
$scheduleCard = chat_cards($thread)['schedule_request'] ?? [];
check(($scheduleCard['scheduled_purchase_status'] ?? null) === 'accepted' && strtotime((string)($scheduleCard['buyer_response_at'] ?? '')) > time() - 300,
    'the schedule card shows the request as accepted, with when the buyer answered');
$poll = api(2, 'chat/fetch_new_messages.php?conv_id=' . $conversation . '&ts=0', null)['body']['messages'] ?? [];
check(count($thread) > 1 && array_column($poll, 'metadata') === array_column($thread, 'metadata'), 'polling from the start returns the same messages as opening the chat');
check(api(3, 'chat/fetch_conversation.php?conv_id=' . $conversation, null)['status'] === 403
    && api(3, 'chat/fetch_new_messages.php?conv_id=' . $conversation . '&ts=0', null)['status'] === 403, 'an outsider cannot read the conversation');
check(rejected(api(2, 'scheduled_purchases/cancel.php', ['request_id' => $request])), 'completed purchase cannot be cancelled');
check(rejected(api(1, 'seller_dashboard/delete_listing.php', ['id' => $product])), 'sold listing and receipt cannot be deleted');

[$product, $conversation] = fixture();
[$otherProduct, $otherConversation] = fixture();
check(rejected(schedule($product, $otherConversation)), 'schedule cannot target a chat for another product');
$first = schedule($product, $conversation);
check(ok($first), 'first schedule is created');
check(rejected(schedule($product, $conversation)), 'duplicate pending schedule is rejected');

// A direct multipart request must not bypass the listing edit restrictions.
foreach (['Active', 'Draft', 'Pending', 'Sold', 'sold_flag'] as $state) {
    [$editProduct] = fixture();
    $storedStatus = $state === 'sold_flag' ? 'Active' : $state;
    $soldFlag = $state === 'sold_flag' ? 1 : 0;
    foreach (['Active', 'Draft'] as $targetStatus) {
        // Start each transition from the advertised state, even after a successful edit.
        $conn->query("UPDATE INVENTORY SET item_status='$storedStatus', sold=$soldFlag, title='Lifecycle desk', listing_price=25 WHERE product_id=$editProduct");
        $fields = [
            'mode' => 'update', 'id' => (string)$editProduct,
            'status' => $targetStatus, 'title' => 'Edited lifecycle desk',
            'description' => 'A desk for lifecycle testing', 'price' => '35',
            'categories[0]' => 'Furniture', 'itemLocation' => 'North Campus', 'condition' => 'Good',
            'existingPhotos[0]' => '/test.jpg',
        ];
        if ($state === 'Active' && $targetStatus === 'Active') {
            $page = "product/view_product.php?product_id=$editProduct";
            check(api(1, "$page&edit=1", null)['status'] === 200, '#206 the owner can load the edit form');
            check(api(4, "$page&edit=1", null)['status'] === 404, '#206 another user cannot load the edit form');
            $outsider = api_multipart(4, 'seller_dashboard/product_listing.php', $fields);
            check($outsider['status'] === 404 && row("SELECT title FROM INVENTORY WHERE product_id=$editProduct")['title'] === 'Lifecycle desk',
                '#22 another user cannot edit the listing');
            $invalid = api_multipart(1, 'seller_dashboard/product_listing.php', ['id' => 'PRODUCT_ID'] + $fields);
            check($invalid['status'] === 400, '#22 a malformed product ID is refused');
        }
        $edit = api_multipart(1, 'seller_dashboard/product_listing.php', $fields);
        [$httpStatus, $body] = [$edit['status'], $edit['body']];
        $blocked = in_array($state, ['Pending', 'Sold', 'sold_flag'], true);
        check($httpStatus === ($blocked ? 403 : 200), "$state listing edit to $targetStatus returns the expected status ($httpStatus: " . json_encode($body) . ')');
        $saved = row("SELECT title, listing_price, item_status, sold FROM INVENTORY WHERE product_id=$editProduct");
        if ($blocked) {
            check(($body['error'] ?? '') === 'Pending or sold listings cannot be edited.', "$state edit reaches the state guard");
            check($saved['title'] === 'Lifecycle desk' && $saved['item_status'] === $storedStatus
                && (float)$saved['listing_price'] === 25.0 && (int)$saved['sold'] === $soldFlag, "$state edit leaves the listing unchanged");
        } else {
            check(($body['prod_id'] ?? null) === $editProduct && $saved['title'] === $fields['title']
                && (float)$saved['listing_price'] === 35.0 && $saved['item_status'] === $targetStatus,
                "#206 #125 $state to $targetStatus saves the edits on the original listing");
            $view = api(2, "product/view_product.php?product_id=$editProduct", null);
            check($targetStatus === 'Draft' ? $view['status'] === 404 : ($view['body']['title'] ?? null) === $fields['title'],
                "#206 #125 buyers see the updated title only when published ($state to $targetStatus)");
        }
    }
}

// A draft may be saved before the seller has chosen a photo; publishing still
// requires one. This was the draft bug: the photo check ran for both statuses.
[$draftProduct] = fixture();
$conn->query("UPDATE INVENTORY SET item_status='Draft', photos=NULL WHERE product_id=$draftProduct");
$draftPayload = [
    'mode' => 'update', 'id' => (string)$draftProduct,
    'title' => 'Draft without a photo', 'description' => 'Still deciding',
    'price' => '25', 'categories[0]' => 'Furniture',
    'itemLocation' => 'North Campus', 'condition' => 'Good',
];
$draftSave = api_multipart(1, 'seller_dashboard/product_listing.php', $draftPayload + ['status' => 'Draft']);
check(ok($draftSave), 'a draft can be saved before any photo is added');
$publishSave = api_multipart(1, 'seller_dashboard/product_listing.php', $draftPayload + ['status' => 'Active']);
check($publishSave['status'] === 400 && str_contains((string)($publishSave['body']['error'] ?? ''), 'At least one photo'),
    'publishing the same listing still requires a photo');
foreach (['Active', 'Pending', 'Sold'] as $state) {
    check(rejected(api(1, 'seller_dashboard/set_item_status.php', ['id' => $draftProduct, 'status' => $state])),
        "a draft cannot skip the listing checks by switching straight to $state");
}
check(row("SELECT item_status FROM INVENTORY WHERE product_id=$draftProduct")['item_status'] === 'Draft', 'the refused draft stays a draft');

foreach (['Draft', 'Sold'] as $state) {
    [$product, $conversation] = fixture();
    $conn->query("UPDATE INVENTORY SET item_status='$state' WHERE product_id=$product");
    check(rejected(schedule($product, $conversation)), "$state listing cannot be scheduled");
    [$product, $conversation] = fixture();
    $request = (int)schedule($product, $conversation)['body']['data']['request_id'];
    $conn->query("UPDATE INVENTORY SET item_status='$state' WHERE product_id=$product");
    check(rejected(api(2, 'scheduled_purchases/respond.php', ['request_id' => $request, 'action' => 'accept'])), "old schedule cannot accept a $state listing");
}

// A meetup that is over is closed with the Confirm Purchase form, not cancelled.
[$product, $conversation] = fixture();
$request = accepted($product, $conversation);
$canCancel = static function (int $user, string $list) use ($request): ?bool {
    $rows = array_column(api($user, "scheduled_purchases/$list.php", null)['body']['data'] ?? [], null, 'request_id');
    return $rows[$request]['can_cancel'] ?? null;
};
check($canCancel(1, 'list_seller') === true && $canCancel(2, 'list_buyer') === true, 'an upcoming purchase can be cancelled by either side');
$conn->query("UPDATE scheduled_purchase_requests SET meeting_at=DATE_SUB(NOW(), INTERVAL 10 MINUTE) WHERE request_id=$request");
check($canCancel(2, 'list_buyer') === true, 'a meetup that just started can still be cancelled');
$conn->query("UPDATE scheduled_purchase_requests SET meeting_at=DATE_SUB(NOW(), INTERVAL 5 DAY) WHERE request_id=$request");
check($canCancel(1, 'list_seller') === false && $canCancel(2, 'list_buyer') === false, 'neither side is offered Cancel on a past purchase');
check(api(1, 'scheduled_purchases/cancel.php', ['request_id' => $request])['status'] === 409
    && api(2, 'scheduled_purchases/cancel.php', ['request_id' => $request])['status'] === 409
    && row("SELECT status FROM scheduled_purchase_requests WHERE request_id=$request")['status'] === 'accepted', 'a past purchase cannot be cancelled');
$noShow = (int)confirm($product, $conversation, $request, false)['body']['data']['confirm_request_id'];
api(2, 'confirm_purchases/respond.php', ['confirm_request_id' => $noShow, 'action' => 'accept']);
check(row("SELECT item_status FROM INVENTORY WHERE product_id=$product")['item_status'] === 'Active', 'a past no-show is released by the Confirm Purchase form');

[$product, $conversation] = fixture();
$request = (int)schedule($product, $conversation)['body']['data']['request_id'];
$conn->query("UPDATE scheduled_purchase_requests SET meeting_at=DATE_SUB(NOW(), INTERVAL 5 DAY) WHERE request_id=$request");
check(ok(api(1, 'scheduled_purchases/cancel.php', ['request_id' => $request])), 'a past request the buyer never answered can still be withdrawn, since it has no Confirm Purchase form');

[$product, $conversation] = fixture();
$request = accepted($product, $conversation);
$confirmationId = (int)confirm($product, $conversation, $request)['body']['data']['confirm_request_id'];
check(ok(api(2, 'scheduled_purchases/cancel.php', ['request_id' => $request])), 'buyer can cancel before completion');
check(rejected(api(2, 'confirm_purchases/respond.php', ['confirm_request_id' => $confirmationId, 'action' => 'accept'])), 'cancelled schedule cannot be completed through old confirmation');
check((int)row("SELECT sold FROM INVENTORY WHERE product_id=$product")['sold'] === 0, 'cancelled purchase leaves listing unsold');

[$product, $conversation] = fixture();
$request = accepted($product, $conversation);
$confirmationId = (int)confirm($product, $conversation, $request)['body']['data']['confirm_request_id'];
api(2, 'scheduled_purchases/cancel.php', ['request_id' => $request]);
$conn->query("UPDATE confirm_purchase_requests SET expires_at=DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE confirm_request_id=$confirmationId");
require_once __DIR__ . '/../confirm_purchases/helpers.php';
$conn->begin_transaction();
auto_finalize_confirm_request($conn, row("SELECT * FROM confirm_purchase_requests WHERE confirm_request_id=$confirmationId"));
$conn->commit();
check((int)row("SELECT sold FROM INVENTORY WHERE product_id=$product")['sold'] === 0, 'cancelled confirmation cannot auto-complete later');

// Once the buyer's 24 hours are up the sale stands, even if nothing has accepted it yet.
[$product, $conversation] = fixture();
$request = accepted($product, $conversation);
$confirmationId = (int)confirm($product, $conversation, $request)['body']['data']['confirm_request_id'];
$conn->query("UPDATE confirm_purchase_requests SET expires_at=DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE confirm_request_id=$confirmationId");
check(api(1, 'scheduled_purchases/cancel.php', ['request_id' => $request])['status'] === 409, 'seller cannot cancel after the 24-hour auto-accept deadline');
check(row("SELECT status FROM confirm_purchase_requests WHERE confirm_request_id=$confirmationId")['status'] === 'auto_accepted'
    && row("SELECT status FROM scheduled_purchase_requests WHERE request_id=$request")['status'] === 'accepted'
    && (int)row("SELECT sold FROM INVENTORY WHERE product_id=$product")['sold'] === 1, 'a late cancel attempt completes the sale instead');

[$product, $conversation] = fixture();
$request = accepted($product, $conversation);
check(rejected(api(1, 'seller_dashboard/set_item_status.php', ['id' => $product, 'status' => 'Active'])), 'reserved listing cannot be manually reactivated');

[$product, $conversation] = fixture();
$request = accepted($product, $conversation);
$confirmationId = (int)confirm($product, $conversation, $request, false)['body']['data']['confirm_request_id'];
api(2, 'confirm_purchases/respond.php', ['confirm_request_id' => $confirmationId, 'action' => 'accept']);
check(row("SELECT item_status FROM INVENTORY WHERE product_id=$product")['item_status'] === 'Active', 'unsuccessful exchange releases listing');
$secondConversation = (int)api(3, 'chat/ensure_conversation.php', ['product_id' => $product])['body']['conv_id'];
$secondRequest = (int)schedule($product, $secondConversation)['body']['data']['request_id'];
check(ok(api(3, 'scheduled_purchases/respond.php', ['request_id' => $secondRequest, 'action' => 'accept'])), 'another buyer can reserve after unsuccessful exchange');
check(rejected(confirm($product, $conversation, $request)), 'old unsuccessful schedule cannot steal a newer reservation');
$secondConfirmationId = (int)confirm($product, $secondConversation, $secondRequest)['body']['data']['confirm_request_id'];
check($secondConfirmationId > $confirmationId, 'second buyer has a newer confirmation on the same listing');
$firstBuyerReceipt = api(2, 'receipt/view_receipt.php?product_id=' . $product, null);
check(ok($firstBuyerReceipt), 'first buyer can still open their receipt after another buyer confirms');
check(ok(api(3, 'receipt/view_receipt.php?product_id=' . $product, null)), 'second buyer can open their receipt');
$otherReceipt = api(4, 'receipt/view_receipt.php?product_id=' . $product, null);
$missingReceipt = api(4, 'receipt/view_receipt.php?product_id=' . ($product + 1000000), null);
check($otherReceipt['status'] === 404 && $missingReceipt['status'] === 404,
    'an unrelated user cannot open a receipt, and the answer matches an unknown one');

// A declined Confirm Purchase form can be sent once more, not over and over.
[$product, $conversation] = fixture();
$request = accepted($product, $conversation);
$decline = fn(array $form): array => api(2, 'confirm_purchases/respond.php',
    ['confirm_request_id' => (int)($form['body']['data']['confirm_request_id'] ?? 0), 'action' => 'decline']);
$canConfirm = fn(): array => api(1, 'confirm_purchases/status.php', ['conversation_id' => $conversation, 'product_id' => $product])['body']['data'] ?? [];
$declineNotice = fn(): string => (string)(row("SELECT message FROM notifications WHERE scheduled_request_id=$request AND type='confirm_declined' ORDER BY notification_id DESC LIMIT 1")['message'] ?? '');
check(ok($decline(confirm($product, $conversation, $request))) && ($canConfirm()['can_confirm'] ?? null) === true
    && str_contains($declineNotice(), 'send an updated form'), 'seller may send the form again after one decline');
check(ok($decline(confirm($product, $conversation, $request))), 'buyer can decline the second form');
$third = confirm($product, $conversation, $request);
check($third['status'] === 409 && ($canConfirm()['can_confirm'] ?? null) === false && ($canConfirm()['reason_code'] ?? '') === 'declined_twice'
    && !str_contains($declineNotice(), 'send an updated form'), 'a form declined twice cannot be sent a third time');
$conn->query("UPDATE scheduled_purchase_requests SET meeting_at=DATE_SUB(NOW(), INTERVAL 5 DAY) WHERE request_id=$request");
check(ok(api(1, 'scheduled_purchases/cancel.php', ['request_id' => $request])), 'seller can still cancel after two declines, even once the meetup is over');
$request = accepted($product, $conversation);
check(ok(confirm($product, $conversation, $request)), 'a new schedule starts with a fresh form');

[$product, $conversation] = fixture();
$request = accepted($product, $conversation);
check(ok(api(1, 'seller_dashboard/delete_listing.php', ['id' => $product])), 'seller can delete unsold listing with a schedule');
check((int)row("SELECT item_deleted FROM conversations WHERE conv_id=$conversation")['item_deleted'] === 1, 'listing deletion closes chat');
check(rejected(api(2, 'chat/create_message.php', ['conv_id' => $conversation, 'receiver_id' => 1, 'content' => 'Still here?'])), 'closed chat rejects text messages');
check(rejected(api(2, 'scheduled_purchases/respond.php', ['request_id' => $request, 'action' => 'accept'])), 'deleted listing rejects stale schedule card');
check(rejected(confirm($product, $conversation, $request)), 'deleted listing rejects confirmation');

// Requests still waiting on the buyer close with the listing, prompts included.
$card = static fn(int $conversation, string $type): array =>
    chat_cards(api(2, "chat/fetch_conversation.php?conv_id=$conversation", null)['body']['messages'] ?? [])[$type] ?? [];
$prompts = static fn(int $request): int =>
    (int)row("SELECT COUNT(*) AS c FROM notifications WHERE scheduled_request_id=$request AND type IN ('schedule_request','confirm_request')")['c'];
[$product, $conversation] = fixture();
$request = (int)schedule($product, $conversation)['body']['data']['request_id'];
check($prompts($request) === 1 && ok(api(1, 'seller_dashboard/delete_listing.php', ['id' => $product]))
    && ($card($conversation, 'schedule_request')['scheduled_purchase_status'] ?? '') === 'cancelled' && $prompts($request) === 0, 'deleting a listing cancels its unanswered schedule request');
[$product, $conversation] = fixture();
$request = accepted($product, $conversation);
confirm($product, $conversation, $request);
check($prompts($request) === 1 && ok(api(1, 'seller_dashboard/delete_listing.php', ['id' => $product]))
    && ($card($conversation, 'confirm_request')['confirm_purchase_status'] ?? '') === 'seller_cancelled' && $prompts($request) === 0, 'deleting a listing cancels its unanswered confirmation');

// A chat shows an expired request as expired, on opening and while it is open.
foreach (['fetch_conversation', 'fetch_new_messages'] as $reader) {
    [$product, $conversation] = fixture();
    $request = (int)schedule($product, $conversation)['body']['data']['request_id'];
    $conn->query("UPDATE scheduled_purchase_requests SET meeting_at=DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE request_id=$request");
    $cards = chat_cards(api(2, "chat/$reader.php?conv_id=$conversation", null)['body']['messages'] ?? []);
    check(($cards['schedule_request']['scheduled_purchase_status'] ?? '') === 'expired' && isset($cards['schedule_expired']), "$reader expires a request whose meeting time has passed");
}

// Deleting the listing is no way around the 24-hour deadline either.
[$product, $conversation] = fixture();
$request = accepted($product, $conversation);
$confirmationId = (int)confirm($product, $conversation, $request)['body']['data']['confirm_request_id'];
$conn->query("UPDATE confirm_purchase_requests SET expires_at=DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE confirm_request_id=$confirmationId");
check(api(1, 'seller_dashboard/delete_listing.php', ['id' => $product])['status'] === 409, 'seller cannot delete a listing after the 24-hour auto-accept deadline');
$soldRow = row("SELECT sold, sold_to, date_sold FROM INVENTORY WHERE product_id=$product");
check((int)($soldRow['sold'] ?? 0) === 1 && (int)$soldRow['sold_to'] === 2
    && row("SELECT status FROM confirm_purchase_requests WHERE confirm_request_id=$confirmationId")['status'] === 'auto_accepted', 'a late delete attempt completes the sale instead');
check(ok(api(2, "receipt/view_receipt.php?product_id=$product", null)), 'the buyer keeps their receipt after a late delete attempt');
$campusToday = (new DateTime('now', new DateTimeZone('America/New_York')))->format('Y-m-d');
check(($soldRow['date_sold'] ?? '') === $campusToday, 'a sale is dated by the campus calendar');

// Wishlist adds are decided by the unique key; a repeat add is a 400, not a 500.
[$product, $conversation] = fixture();
check(ok(api(2, 'wishlist/add_to_wishlist.php', ['product_id' => $product])), 'buyer can wishlist a listing');
$repeatAdd = api(2, 'wishlist/add_to_wishlist.php', ['product_id' => $product]);
check($repeatAdd['status'] === 400 && ($repeatAdd['body']['error'] ?? '') === 'Product already in wishlist', 'repeat wishlist add is rejected cleanly');
check((int)row("SELECT wishlisted FROM INVENTORY WHERE product_id=$product")['wishlisted'] === 1, 'repeat wishlist add does not double-count');

// Chat media is participant-only and answers errors as JSON.
$introMessage = (int)row("SELECT message_id FROM messages WHERE conv_id=$conversation ORDER BY message_id LIMIT 1")['message_id'];
$outsider = http_get(4, 'chat/serve_chat_image.php?message_id=' . $introMessage);
check(error_is($outsider, 403, 'forbidden'), 'non-participant cannot fetch chat media');
check(str_starts_with($outsider['type'], 'application/json'), 'chat media errors are sent as JSON');
check((http_get(2, 'chat/serve_chat_image.php?message_id=' . $introMessage)['body']['error'] ?? '') === 'no_image', 'participant gets no_image for a text message');

// Whether a listing has an open purchase is the seller's to know.
[$product, $conversation] = fixture();
check((api(1, 'scheduled_purchases/check_active.php', ['product_id' => $product])['body']['has_active'] ?? null) === false, 'seller sees no open purchase before scheduling');
accepted($product, $conversation);
check((api(1, 'scheduled_purchases/check_active.php', ['product_id' => $product])['body']['has_active'] ?? null) === true, 'seller sees the open purchase on their listing');
foreach ([2 => 'the buyer', 4 => 'an outsider'] as $other => $who) {
    $probe = api($other, 'scheduled_purchases/check_active.php', ['product_id' => $product]);
    check($probe['status'] === 404 && !array_key_exists('has_active', $probe['body'] ?? []), "$who cannot probe another seller's listing for open purchases");
}
check(ok(api(1, 'scheduled_purchases/cancel.php', ['request_id' => (int)row("SELECT request_id FROM scheduled_purchase_requests WHERE inventory_product_id=$product")['request_id']])), 'seller releases the probe fixture');

// Usernames come from email addresses, so a user id only resolves for yourself
// or someone you share a conversation with.
check(is_string(api(2, 'profile/get_username.php?user_id=1', null)['body']['username'] ?? null), 'a chat partner can look up the other username');
check((api(4, 'profile/get_username.php?user_id=4', null)['body']['username'] ?? '') === 'lifecycle4', 'a user can look up their own username');
$stranger = api(4, 'profile/get_username.php?user_id=2', null);
check($stranger['status'] === 404 && !array_key_exists('username', $stranger['body'] ?? []), 'a stranger cannot turn a user id into a username');

// Reports are capped per reporter so one account cannot flood the moderators.
[$product] = fixture();
$lastReport = null;
for ($i = 0; $i < 10; $i++) $lastReport = api(2, 'moderation/report_listing.php', ['product_id' => $product, 'reason' => 'spam']);
check(ok($lastReport), 'the 10th listing report in a window is accepted');
check((int)row("SELECT COUNT(*) AS c FROM listing_reports WHERE product_id=$product AND reporter_id=2")['c'] === 1, 'repeated reports of one listing stay a single report');
check(api(2, 'moderation/report_listing.php', ['product_id' => $product, 'reason' => 'spam'])['status'] === 429, 'the 11th listing report in a window is refused');
$reportPath = 'moderation/report_listing.php';
$other = ['product_id' => $product, 'reason' => 'other'];
foreach (['   ', str_repeat('x', 501)] as $details) {
    check(api(3, $reportPath, $other + ['details' => $details])['status'] === 400, '#263 other requires 1 to 500 characters');
}
$secondReport = api(3, $reportPath, ['product_id' => $product, 'reason' => 'scam']);
check(ok($secondReport), "one reporter's cap does not block another reporter");
$reportId = (int)$secondReport['body']['report_id'];
$updated = api(3, $reportPath, $other + ['details' => str_repeat('x', 500)]);
check(ok($updated) && (int)$updated['body']['report_id'] === $reportId
    && row("SELECT reason FROM listing_reports WHERE report_id=$reportId")['reason'] === 'other',
    '#263 a 500-character report updates the original report');
check(api(1, 'moderation/report_listing.php', ['product_id' => $product, 'reason' => 'spam'])['status'] === 409, 'a seller cannot report their own listing');

$conn->query("UPDATE user_accounts SET role='moderator' WHERE user_id=4");
$resolve = 'moderation/resolve_listing_report.php';
$remove = ['report_id' => $reportId, 'action' => 'remove'];
check(api(3, $resolve, $remove)['status'] === 403, '#251 a reporter cannot moderate their own report');
$dismiss = api(4, $resolve, ['report_id' => $lastReport['body']['report_id'], 'action' => 'dismiss']);
check(($dismiss['body']['status'] ?? '') === 'dismissed' && ok(api(2, "product/view_product.php?product_id=$product", null)),
    '#251 dismissal leaves the listing visible');
$removed = api(4, $resolve, $remove);
check(($removed['body']['status'] ?? '') === 'removed' && api(2, "product/view_product.php?product_id=$product", null)['status'] === 404,
    '#251 removal hides the listing from buyers');
foreach ([1 => 'listing_removed', 2 => 'listing_report_dismissed', 3 => 'listing_report_resolved'] as $recipient => $type) {
    check((int)row("SELECT COUNT(*) AS n FROM notifications WHERE recipient_user_id=$recipient AND type='$type'")['n'] === 1,
        "#142 user $recipient receives one $type notification");
}

// Notifications: delete one, clear all, and never touch another user's.
$conn->query("INSERT INTO notifications (recipient_user_id,type,title,message,idempotency_key) VALUES
    (2,'test','Mine A','m','lifecycle-n1'), (2,'test','Mine B','m','lifecycle-n2'), (3,'test','Theirs','m','lifecycle-n3')");
$mineA = (int)row("SELECT notification_id AS id FROM notifications WHERE idempotency_key='lifecycle-n1'")['id'];
$theirs = (int)row("SELECT notification_id AS id FROM notifications WHERE idempotency_key='lifecycle-n3'")['id'];
check(api(2, 'wishlist/delete_notification.php', ['notification_id' => $theirs])['status'] === 404
    && (int)row("SELECT COUNT(*) AS c FROM notifications WHERE notification_id=$theirs")['c'] === 1, "a user cannot delete another user's notification");
check(ok(api(2, 'wishlist/delete_notification.php', ['notification_id' => $mineA]))
    && (int)row("SELECT COUNT(*) AS c FROM notifications WHERE notification_id=$mineA")['c'] === 0, 'a user can delete one of their own notifications');
check(api(2, 'wishlist/delete_notification.php', ['notification_id' => $mineA])['status'] === 404, 'deleting the same notification twice reports not found');
// Notifications scheduled for later are not visible yet, so clear all leaves them.
$visible = 'recipient_user_id=2 AND available_at <= NOW()';
$before = (int)row("SELECT COUNT(*) AS c FROM notifications WHERE $visible")['c'];
$cleared = api(2, 'wishlist/clear_notifications.php');
check($before > 0 && ok($cleared) && ($cleared['body']['rows_affected'] ?? null) === $before
    && (int)row("SELECT COUNT(*) AS c FROM notifications WHERE $visible")['c'] === 0, "clear all removes every visible notification the user has");
check((int)row("SELECT COUNT(*) AS c FROM notifications WHERE notification_id=$theirs")['c'] === 1, "clear all leaves other users' notifications alone");

// Last: this deletes buyer 2.
[$product, $conversation] = fixture();
accepted($product, $conversation);
[$saved] = fixture();
check(ok(api(2, 'wishlist/add_to_wishlist.php', ['product_id' => $saved]))
    && (int)row("SELECT wishlisted FROM INVENTORY WHERE product_id=$saved")['wishlisted'] === 1, '#168 a save counts on the listing');
[$drifted] = fixture();
[$drifted2] = fixture();
foreach ([$drifted, $drifted2] as $id) $conn->query("INSERT INTO wishlist (user_id, product_id) VALUES (2, $id)");
check(ok(api(2, 'wishlist/remove_from_wishlist.php', ['product_id' => $drifted2]))
    && (int)row("SELECT wishlisted FROM INVENTORY WHERE product_id=$drifted2")['wishlisted'] === 0, 'a save can be removed when the count is already 0');
$deleteBuyer = static fn(string $email, string $pass): array =>
    api(2, 'auth/delete_account.php', ['confirmation' => $email, 'currentPassword' => $pass]);
check($deleteBuyer(harness_email(3), $password)['status'] === 400, '#168 deletion requires the matching email');
check($deleteBuyer(harness_email(2), 'Wrong-Pass-1')['status'] === 401
    && ok(api(2, 'auth/me.php', null)), '#168 an incorrect password leaves the account intact');
check(ok($deleteBuyer(harness_email(2), $password)), '#168 buyer can delete their account');
check(api(harness_guest(), 'auth/login.php', ['email' => harness_email(2), 'password' => $password])['status'] === 401,
    '#168 the deleted account can no longer sign in');
check(row("SELECT item_status FROM INVENTORY WHERE product_id=$product")['item_status'] === 'Active', 'buyer account deletion puts their reserved item back on sale');
check((int)row("SELECT wishlisted FROM INVENTORY WHERE product_id=$saved")['wishlisted'] === 0, '#168 a deleted account no longer counts as a save');
check((int)row("SELECT wishlisted FROM INVENTORY WHERE product_id=$drifted")['wishlisted'] === 0, '#168 a count already at 0 does not block deletion');

// Ban: seller 1 is banned by moderator 4 while buyer 3 holds a reservation.
[$product, $conversation] = fixture(3);
$request = (int)schedule($product, $conversation)['body']['data']['request_id'];
check(ok(api(3, 'scheduled_purchases/respond.php', ['request_id' => $request, 'action' => 'accept'])), 'buyer reserves before the seller is banned');
[$lateProduct, $lateConversation] = fixture(3);
$lateRequest = (int)schedule($lateProduct, $lateConversation)['body']['data']['request_id'];
api(3, 'scheduled_purchases/respond.php', ['request_id' => $lateRequest, 'action' => 'accept']);
$lateConfirmation = (int)confirm($lateProduct, $lateConversation, $lateRequest)['body']['data']['confirm_request_id'];
$conn->query("UPDATE confirm_purchase_requests SET expires_at=DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE confirm_request_id=$lateConfirmation");
check(ok(api(4, 'moderation/ban_user.php', ['user_id' => 1, 'banned' => true, 'reason' => 'Lifecycle test'])), 'moderator can ban the seller');
check(row("SELECT status FROM confirm_purchase_requests WHERE confirm_request_id=$lateConfirmation")['status'] === 'auto_accepted'
    && (int)row("SELECT sold FROM INVENTORY WHERE product_id=$lateProduct")['sold'] === 1, 'a ban keeps a sale whose 24-hour deadline had passed');
check(row("SELECT status FROM scheduled_purchase_requests WHERE request_id=$request")['status'] === 'cancelled', "banning cancels the banned user's open schedules");
check(row("SELECT item_status FROM INVENTORY WHERE product_id=$product")['item_status'] === 'Active', 'the reserved item is released when its seller is banned');
$results = api(3, 'search/get_search_items.php', ['q' => 'Lifecycle desk'])['body'] ?? [];
check(!in_array($product, array_map(static fn($r) => (int)($r['id'] ?? 0), is_array($results) ? $results : []), true), "a banned seller's listings are hidden from search");
check(api(3, 'product/view_product.php?product_id=' . $product, null)['status'] === 404, "a banned seller's product page is hidden");
check(rejected(api(3, 'chat/ensure_conversation.php', ['product_id' => $product])), 'nobody can start a chat with a banned seller');
check(rejected(api(3, 'chat/create_message.php', ['conv_id' => $conversation, 'receiver_id' => 1, 'content' => 'Hello?'])), 'nobody can message a banned seller');
check((int)row("SELECT COUNT(*) AS c FROM moderation_actions WHERE action='ban_user' AND target_user_id=1")['c'] === 1, 'the ban is written to the moderation audit log');
check(ok(api(4, 'moderation/ban_user.php', ['user_id' => 1, 'banned' => false, 'reason' => 'Lifecycle test'])), 'moderator can lift the ban');
check(api(3, 'product/view_product.php?product_id=' . $product, null)['status'] === 200, 'listings come back once the ban is lifted');

// Fill a separate seller's active slots without disturbing the purchase fixtures.
$active = (int)row("SELECT COUNT(*) AS n FROM INVENTORY WHERE seller_id=3 AND item_status='Active'")['n'];
for ($i = $active; $i < 25; $i++) {
    $conn->query("INSERT INTO INVENTORY (title,seller_id,listing_price,photos,item_location) VALUES ('Cap desk',3,25,'[\"/test.jpg\"]','North Campus')");
}
$draft = api_multipart(3, 'seller_dashboard/product_listing.php', ['title' => 'Extra desk', 'status' => 'Draft']);
check(ok($draft), '#125 a seller with 25 active listings can still create an incomplete draft');
$draftId = (int)($draft['body']['product_id'] ?? 0);
$publish = api_multipart(3, 'seller_dashboard/product_listing.php', ['id' => (string)$draftId, 'status' => 'Active'] + $draftPayload);
check($publish['status'] === 403 && str_contains($publish['body']['error'] ?? '', '25 active listings')
    && row("SELECT item_status FROM INVENTORY WHERE product_id=$draftId")['item_status'] === 'Draft',
    '#125 publishing a 26th listing is refused and preserves the draft');
check(row("SELECT date_listed FROM INVENTORY WHERE product_id=$draftId")['date_listed'] === $campusToday, 'a new listing is dated by the campus calendar');

$drafts = (int)row("SELECT COUNT(*) AS n FROM INVENTORY WHERE seller_id=3 AND item_status='Draft'")['n'];
for ($i = $drafts; $i < 25; $i++) {
    $conn->query("INSERT INTO INVENTORY (title,seller_id,item_status) VALUES ('Cap draft',3,'Draft')");
}
$capDraft = static fn(array $fields): array => api_multipart(3, 'seller_dashboard/product_listing.php', $fields + ['title' => 'One draft too many', 'status' => 'Draft']);
$refused = $capDraft([]);
check($refused['status'] === 403 && str_contains($refused['body']['error'] ?? '', '25 drafts'), 'a 26th draft is refused');
$activeId = (int)row("SELECT product_id FROM INVENTORY WHERE seller_id=3 AND item_status='Active' LIMIT 1")['product_id'];
check($capDraft(['mode' => 'update', 'id' => (string)$activeId])['status'] === 403
    && api(3, 'seller_dashboard/set_item_status.php', ['id' => $activeId, 'status' => 'Draft'])['status'] === 403
    && row("SELECT item_status FROM INVENTORY WHERE product_id=$activeId")['item_status'] === 'Active', 'an active listing cannot become a 26th draft');
check(ok($capDraft(['mode' => 'update', 'id' => (string)$draftId])), 'a seller at the draft limit can still edit a draft');

harness_finish();
