<?php
require_once __DIR__ . '/includes/functions.php';

// A file larger than PHP's post_max_size arrives with an empty form.
if (is_admin() && $_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    flash('error', 'The photo is too large for the server. Please use a smaller image.');
    redirect('index.php#models');
}
require_admin_post('index.php#models');

$id = (int) input($_POST, 'id');
$back = "index.php#model-$id";
$fail = function (string $message) use ($back) {
    flash('error', $message);
    redirect($back);
};

$stmt = db()->prepare('SELECT * FROM house_models WHERE id = ?');
$stmt->execute([$id]);
$old = $stmt->fetch();
if (!$old) {
    $fail('Model house not found.');
}
$new = $old;

if (input($_POST, 'edit_details') === '1') {
    $name = input($_POST, 'name');
    $description = str_replace("\r\n", "\n", input($_POST, 'description'));
    $price = input($_POST, 'price');
    if ($name === '' || text_length($name) > 100) {
        $fail('The model name is required (up to 100 characters).');
    }
    if ($description === '' || text_length($description) > 1000) {
        $fail('The description is required (up to 1000 characters).');
    }
    if (!is_numeric($price) || (float) $price < 1 || (float) $price > 999999999) {
        $fail('Please enter a valid price.');
    }
    $new['name'] = $name;
    $new['description'] = $description;
    $new['price'] = number_format((float) $price, 2, '.', '');
}

$uploaded = null;
$upload = $_FILES['photo'] ?? null;
if ($upload && $upload['error'] !== UPLOAD_ERR_NO_FILE) {
    if (in_array($upload['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $upload['size'] > MAX_PHOTO_BYTES) {
        $fail('The photo is too large. The limit is 5 MB (or your PHP upload_max_filesize, if lower).');
    }
    if ($upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
        $fail('The photo did not upload. Please try again.');
    }
    // Check the real file contents, not just the file name.
    $info = @getimagesize($upload['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) {
        $fail('Please upload a JPG, PNG or WEBP image.');
    }
    $uploaded = sprintf('model-%d-%s-%s.%s', $id, date('Ymd-His'), bin2hex(random_bytes(3)), $types[$info[2]]);
    if (!is_writable(PHOTO_DIR) || !move_uploaded_file($upload['tmp_name'], PHOTO_DIR . DIRECTORY_SEPARATOR . $uploaded)) {
        $fail('Could not save the photo. Check that the "model houses" folder is writable.');
    }
    $new['photo'] = $uploaded;
}

$changed = array_values(array_filter(['name', 'description', 'price', 'photo'], fn($f) => (string) $new[$f] !== (string) $old[$f]));
if (!$changed) {
    flash('success', 'No changes to save.');
    redirect($back);
}

$pdo = db();
try {
    $pdo->beginTransaction();
    // Keep both the old and new versions as a database backup. Old photo files are kept too.
    $history = $pdo->prepare('INSERT INTO house_model_history (model_id, version_label, name, description, price, photo, changed_by) VALUES (?,?,?,?,?,?,?)');
    foreach (['before' => $old, 'after' => $new] as $label => $version) {
        $history->execute([$id, $label, $version['name'], $version['description'], $version['price'], $version['photo'], $_SESSION['user']['username']]);
    }
    $pdo->prepare('UPDATE house_models SET name = ?, description = ?, price = ?, photo = ?, updated_at = ? WHERE id = ?')
        ->execute([$new['name'], $new['description'], $new['price'], $new['photo'], date('Y-m-d H:i:s'), $id]);
    log_activity('model_updated', "Model #$id ({$new['name']}) changed: " . implode(', ', $changed));
    $pdo->commit();
    flash('success', $new['name'] . ' was saved.');
} catch (PDOException $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($uploaded) {
        @unlink(PHOTO_DIR . DIRECTORY_SEPARATOR . $uploaded);
    }
    error_log('Model not saved: ' . $ex->getMessage());
    flash('error', 'The changes could not be saved.');
}
redirect($back);
