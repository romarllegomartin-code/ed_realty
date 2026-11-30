<?php
/** Shared by the online inquiry form and the walk-in client form. */
const INQUIRY_FIELDS = ['full_name', 'age', 'address', 'contact_number', 'email', 'model_id', 'preferred_at'];

function blank_inquiry(): array
{
    return array_fill_keys(INQUIRY_FIELDS, '');
}

/** Returns [error messages, the cleaned record or null]. */
function validate_inquiry(array $old, array $modelsById, bool $walkIn = false): array
{
    $errors = [];
    if (text_length($old['full_name']) < 2 || text_length($old['full_name']) > 120) {
        $errors[] = 'Please enter your name (2 to 120 characters).';
    }
    $age = filter_var($old['age'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 18, 'max_range' => 120]]);
    if ($age === false) {
        $errors[] = 'Please enter a valid age (18 to 120).';
    }
    if (text_length($old['address']) < 5 || text_length($old['address']) > 300) {
        $errors[] = 'Please enter your complete address (5 to 300 characters).';
    }
    if (!preg_match('/^[0-9+()\-\s]{7,30}$/', $old['contact_number']) || strlen(preg_replace('/\D/', '', $old['contact_number'])) < 7) {
        $errors[] = 'Please enter a valid contact number.';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || strlen($old['email']) > 150) {
        $errors[] = 'Please enter a valid e-mail address.';
    }
    $model = $modelsById[(int) $old['model_id']] ?? null;
    if (!$model) {
        $errors[] = 'Please choose a model house.';
    }
    $preferred = DateTime::createFromFormat('Y-m-d\TH:i', substr($old['preferred_at'], 0, 16));
    if (!$preferred || $preferred->format('Y-m-d\TH:i') !== substr($old['preferred_at'], 0, 16)) {
        $errors[] = 'Please choose the best date and time to reach you.';
    } elseif ($walkIn && $preferred->format('Y-m-d') < date('Y-m-d')) {
        $errors[] = 'The best date and time to reach cannot be before today.';
    } elseif (!$walkIn && $preferred->getTimestamp() <= time()) {
        $errors[] = 'The best date and time to reach you must be in the future.';
    }

    if ($errors) {
        return [$errors, null];
    }
    return [[], [
        'full_name' => $old['full_name'], 'age' => $age, 'address' => $old['address'],
        'contact_number' => $old['contact_number'], 'email' => $old['email'],
        'model_id' => (int) $model['id'], 'model_name' => $model['name'], 'model_price' => $model['price'],
        'preferred_at' => $preferred->format('Y-m-d H:i:00'), 'ip_address' => client_ip(),
        'created_at' => date('Y-m-d H:i:s'), 'source' => $walkIn ? 'walk-in' : 'online',
    ]];
}

/** Saves the inquiry, its backup copy and the log entry. Returns [id, ticket number]. */
function save_inquiry(array $record): array
{
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $columns = implode(',', array_keys($record));
        $marks = implode(',', array_fill(0, count($record), '?'));
        $pdo->prepare("INSERT INTO inquiries ($columns) VALUES ($marks)")->execute(array_values($record));

        // The database ID guarantees that two customers never get the same ticket.
        $id = (int) $pdo->lastInsertId();
        $ticket = (TICKET_START + $id - 1) . '-' . date('Ymd', strtotime($record['created_at']));
        $pdo->prepare('UPDATE inquiries SET ticket_number = ? WHERE id = ?')->execute([$ticket, $id]);

        $snapshot = json_encode(['id' => $id, 'ticket_number' => $ticket] + $record, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $pdo->prepare('INSERT INTO inquiries_backup (inquiry_id, ticket_number, snapshot) VALUES (?,?,?)')->execute([$id, $ticket, $snapshot]);
        log_activity($record['source'] === 'walk-in' ? 'walkin_saved' : 'inquiry_submitted', "Ticket $ticket for {$record['model_name']}");
        $pdo->commit();
        return [$id, $ticket];
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}

function inquiry_fields(array $old, array $models, string $minTime): void
{ ?>
            <label class="wide">NAME <input type="text" name="full_name" required minlength="2" maxlength="120" autocomplete="name" value="<?= e($old['full_name']) ?>"></label>
            <label>AGE <input type="number" name="age" required min="18" max="120" value="<?= e($old['age']) ?>"></label>
            <label>CONTACT NUMBER <input type="tel" name="contact_number" required maxlength="30" pattern="[0-9+\(\)\- ]{7,30}" autocomplete="tel" value="<?= e($old['contact_number']) ?>"></label>
            <label class="wide">COMPLETE ADDRESS <textarea name="address" rows="2" required minlength="5" maxlength="300" autocomplete="street-address"><?= e($old['address']) ?></textarea></label>
            <label class="wide">E-MAIL ADDRESS <input type="email" name="email" required maxlength="150" autocomplete="email" value="<?= e($old['email']) ?>"></label>
            <label>MODEL HOUSE
                <select name="model_id" required>
                    <option value="">-- Select a model --</option>
                    <?php foreach ($models as $m): ?>
                        <option value="<?= (int) $m['id'] ?>" <?= (int) $old['model_id'] === (int) $m['id'] ? 'selected' : '' ?>><?= e($m['name'] . ' - ' . peso($m['price'])) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>BEST TIME AND DATE TO REACH <input type="datetime-local" name="preferred_at" required min="<?= e($minTime) ?>" value="<?= e($old['preferred_at']) ?>"></label>
<?php }
