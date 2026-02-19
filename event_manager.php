<?php

declare(strict_types=1);

/**
 * Tek dosyalık Etkinlik Organizasyon Yönetimi
 * Çalıştırma: php -S 0.0.0.0:8080 event_manager.php
 */

$db = new PDO('sqlite:' . __DIR__ . '/event_manager.sqlite');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

bootstrap($db);

$action = $_GET['action'] ?? 'dashboard';
$message = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? $action;
    [$message, $action] = handlePost($db, $action, $_POST);
}

$events = $db->query('SELECT * FROM events ORDER BY start_at ASC')->fetchAll();
$currentEventId = (int)($_GET['event_id'] ?? ($_POST['event_id'] ?? ($events[0]['id'] ?? 0)));
$currentEvent = findEvent($events, $currentEventId);

renderPage($db, $events, $currentEvent, $action, $message);

function bootstrap(PDO $db): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS events (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        location TEXT NOT NULL,
        start_at TEXT NOT NULL,
        end_at TEXT NOT NULL,
        status TEXT NOT NULL,
        budget_total REAL NOT NULL DEFAULT 0,
        notes TEXT
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS participants (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        event_id INTEGER NOT NULL,
        full_name TEXT NOT NULL,
        email TEXT,
        phone TEXT,
        ticket_type TEXT NOT NULL,
        payment_status TEXT NOT NULL,
        FOREIGN KEY(event_id) REFERENCES events(id) ON DELETE CASCADE
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS tasks (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        event_id INTEGER NOT NULL,
        title TEXT NOT NULL,
        responsible TEXT,
        due_date TEXT,
        status TEXT NOT NULL,
        FOREIGN KEY(event_id) REFERENCES events(id) ON DELETE CASCADE
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS expenses (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        event_id INTEGER NOT NULL,
        category TEXT NOT NULL,
        vendor TEXT,
        amount REAL NOT NULL,
        paid INTEGER NOT NULL DEFAULT 0,
        FOREIGN KEY(event_id) REFERENCES events(id) ON DELETE CASCADE
    )');

    $db->exec('CREATE TABLE IF NOT EXISTS vendors (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        event_id INTEGER NOT NULL,
        company_name TEXT NOT NULL,
        contact_name TEXT,
        contact_phone TEXT,
        service_type TEXT NOT NULL,
        agreement_status TEXT NOT NULL,
        FOREIGN KEY(event_id) REFERENCES events(id) ON DELETE CASCADE
    )');
}

function handlePost(PDO $db, string $action, array $data): array
{
    if ($action === 'create_event') {
        $stmt = $db->prepare('INSERT INTO events (name, location, start_at, end_at, status, budget_total, notes)
            VALUES (:name, :location, :start_at, :end_at, :status, :budget_total, :notes)');
        $stmt->execute([
            ':name' => trim($data['name']),
            ':location' => trim($data['location']),
            ':start_at' => $data['start_at'],
            ':end_at' => $data['end_at'],
            ':status' => $data['status'],
            ':budget_total' => (float)$data['budget_total'],
            ':notes' => trim($data['notes']),
        ]);

        return ['Etkinlik oluşturuldu.', 'dashboard'];
    }

    $eventId = (int)($data['event_id'] ?? 0);
    if ($eventId <= 0) {
        return ['Önce etkinlik seçmelisiniz.', 'dashboard'];
    }

    if ($action === 'add_participant') {
        $stmt = $db->prepare('INSERT INTO participants (event_id, full_name, email, phone, ticket_type, payment_status)
            VALUES (:event_id, :full_name, :email, :phone, :ticket_type, :payment_status)');
        $stmt->execute([
            ':event_id' => $eventId,
            ':full_name' => trim($data['full_name']),
            ':email' => trim($data['email']),
            ':phone' => trim($data['phone']),
            ':ticket_type' => $data['ticket_type'],
            ':payment_status' => $data['payment_status'],
        ]);

        return ['Katılımcı eklendi.', 'participants'];
    }

    if ($action === 'add_task') {
        $stmt = $db->prepare('INSERT INTO tasks (event_id, title, responsible, due_date, status)
            VALUES (:event_id, :title, :responsible, :due_date, :status)');
        $stmt->execute([
            ':event_id' => $eventId,
            ':title' => trim($data['title']),
            ':responsible' => trim($data['responsible']),
            ':due_date' => $data['due_date'],
            ':status' => $data['status'],
        ]);

        return ['Görev eklendi.', 'tasks'];
    }

    if ($action === 'add_expense') {
        $stmt = $db->prepare('INSERT INTO expenses (event_id, category, vendor, amount, paid)
            VALUES (:event_id, :category, :vendor, :amount, :paid)');
        $stmt->execute([
            ':event_id' => $eventId,
            ':category' => trim($data['category']),
            ':vendor' => trim($data['vendor']),
            ':amount' => (float)$data['amount'],
            ':paid' => isset($data['paid']) ? 1 : 0,
        ]);

        return ['Gider kalemi eklendi.', 'budget'];
    }

    if ($action === 'add_vendor') {
        $stmt = $db->prepare('INSERT INTO vendors (event_id, company_name, contact_name, contact_phone, service_type, agreement_status)
            VALUES (:event_id, :company_name, :contact_name, :contact_phone, :service_type, :agreement_status)');
        $stmt->execute([
            ':event_id' => $eventId,
            ':company_name' => trim($data['company_name']),
            ':contact_name' => trim($data['contact_name']),
            ':contact_phone' => trim($data['contact_phone']),
            ':service_type' => trim($data['service_type']),
            ':agreement_status' => $data['agreement_status'],
        ]);

        return ['Tedarikçi eklendi.', 'vendors'];
    }

    return [null, $action];
}

function findEvent(array $events, int $eventId): ?array
{
    foreach ($events as $event) {
        if ((int)$event['id'] === $eventId) {
            return $event;
        }
    }

    return null;
}

function renderPage(PDO $db, array $events, ?array $currentEvent, string $action, ?string $message): void
{
    $eventId = $currentEvent['id'] ?? 0;
    $participants = $eventId ? fetchByEvent($db, 'participants', $eventId) : [];
    $tasks = $eventId ? fetchByEvent($db, 'tasks', $eventId) : [];
    $expenses = $eventId ? fetchByEvent($db, 'expenses', $eventId) : [];
    $vendors = $eventId ? fetchByEvent($db, 'vendors', $eventId) : [];

    $totalExpense = array_sum(array_map(fn(array $row) => (float)$row['amount'], $expenses));
    $paidExpense = array_sum(array_map(fn(array $row) => ((int)$row['paid'] === 1 ? (float)$row['amount'] : 0), $expenses));
    $budgetTotal = (float)($currentEvent['budget_total'] ?? 0);
    $remainingBudget = $budgetTotal - $totalExpense;

    echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>Etkinlik Organizasyon Merkezi</title>';
    echo '<style>body{font-family:Arial,sans-serif;margin:0;background:#f6f8fb;color:#1f2937}';
    echo 'header{background:#1d4ed8;color:#fff;padding:16px 24px}main{padding:20px;max-width:1200px;margin:auto}';
    echo '.card{background:#fff;border-radius:12px;padding:16px;margin-bottom:16px;box-shadow:0 3px 8px rgba(0,0,0,.08)}';
    echo 'input,select,textarea,button{padding:8px;border:1px solid #cbd5e1;border-radius:8px;margin:4px 0;width:100%}';
    echo 'button{background:#1d4ed8;color:#fff;border:none;cursor:pointer}.grid{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr))}';
    echo 'table{width:100%;border-collapse:collapse}th,td{padding:8px;border-bottom:1px solid #e2e8f0;text-align:left}.tabs a{margin-right:8px;padding:8px 12px;background:#e2e8f0;border-radius:8px;text-decoration:none;color:#0f172a}';
    echo '.alert{background:#dcfce7;color:#166534;padding:10px;border-radius:8px;margin-bottom:12px}</style></head><body>';

    echo '<header><h1>Etkinlik Organizasyon Merkezi</h1><p>Tek panelden etkinlik, katılımcı, görev, bütçe ve tedarikçi yönetimi</p></header><main>';

    if ($message) {
        echo '<div class="alert">' . htmlspecialchars($message) . '</div>';
    }

    echo '<div class="card"><h2>Etkinlikler</h2><form method="get"><label>Aktif Etkinlik</label><select name="event_id" onchange="this.form.submit()">';
    echo '<option value="0">Etkinlik seçin</option>';
    foreach ($events as $event) {
        $selected = ($eventId === (int)$event['id']) ? ' selected' : '';
        echo '<option value="' . (int)$event['id'] . '"' . $selected . '>' . htmlspecialchars($event['name']) . ' (' . htmlspecialchars($event['status']) . ')</option>';
    }
    echo '</select></form>';

    echo '<details><summary>Yeni Etkinlik Oluştur</summary><form method="post">';
    echo hiddenAction('create_event') . '<div class="grid">';
    echo inputText('Etkinlik Adı', 'name', true);
    echo inputText('Lokasyon', 'location', true);
    echo inputDateTime('Başlangıç', 'start_at', true);
    echo inputDateTime('Bitiş', 'end_at', true);
    echo selectField('Durum', 'status', ['Planlama', 'Onay Bekliyor', 'Aktif', 'Tamamlandı']);
    echo inputNumber('Toplam Bütçe', 'budget_total', true);
    echo '</div><label>Notlar</label><textarea name="notes" rows="3"></textarea><button type="submit">Etkinlik Oluştur</button></form></details></div>';

    if (!$currentEvent) {
        echo '<div class="card">Lütfen yönetim için bir etkinlik seçin veya yeni etkinlik oluşturun.</div></main></body></html>';

        return;
    }

    echo '<div class="card"><h2>' . htmlspecialchars($currentEvent['name']) . '</h2><p>' . htmlspecialchars($currentEvent['location']) . ' | ' . htmlspecialchars($currentEvent['start_at']) . ' - ' . htmlspecialchars($currentEvent['end_at']) . '</p>';
    echo '<div class="grid"><div><strong>Katılımcı</strong><br>' . count($participants) . '</div><div><strong>Görev</strong><br>' . count($tasks) . '</div><div><strong>Tedarikçi</strong><br>' . count($vendors) . '</div><div><strong>Kalan Bütçe</strong><br>' . number_format($remainingBudget, 2) . ' ₺</div></div></div>';

    echo '<div class="tabs">';
    foreach (['dashboard' => 'Panel', 'participants' => 'Katılımcılar', 'tasks' => 'Görevler', 'budget' => 'Bütçe', 'vendors' => 'Tedarikçiler'] as $tab => $label) {
        echo '<a href="?event_id=' . $eventId . '&action=' . $tab . '">' . $label . '</a>';
    }
    echo '</div>';

    if ($action === 'participants' || $action === 'dashboard') {
        echo '<div class="card"><h3>Katılımcı Yönetimi</h3><form method="post">' . hiddenAction('add_participant') . hiddenEvent($eventId);
        echo '<div class="grid">' . inputText('Ad Soyad', 'full_name', true) . inputText('E-posta', 'email') . inputText('Telefon', 'phone');
        echo selectField('Bilet Tipi', 'ticket_type', ['Standart', 'VIP', 'Basın', 'Konuşmacı']);
        echo selectField('Ödeme Durumu', 'payment_status', ['Ödendi', 'Beklemede', 'İptal']);
        echo '</div><button type="submit">Katılımcı Ekle</button></form>';
        echo renderTable($participants, ['full_name' => 'Ad Soyad', 'email' => 'E-posta', 'phone' => 'Telefon', 'ticket_type' => 'Bilet', 'payment_status' => 'Ödeme']);
        echo '</div>';
    }

    if ($action === 'tasks' || $action === 'dashboard') {
        echo '<div class="card"><h3>Görev Takibi</h3><form method="post">' . hiddenAction('add_task') . hiddenEvent($eventId);
        echo '<div class="grid">' . inputText('Görev', 'title', true) . inputText('Sorumlu', 'responsible') . inputDate('Teslim Tarihi', 'due_date');
        echo selectField('Durum', 'status', ['Bekliyor', 'Devam Ediyor', 'Tamamlandı']);
        echo '</div><button type="submit">Görev Ekle</button></form>';
        echo renderTable($tasks, ['title' => 'Görev', 'responsible' => 'Sorumlu', 'due_date' => 'Teslim', 'status' => 'Durum']);
        echo '</div>';
    }

    if ($action === 'budget' || $action === 'dashboard') {
        echo '<div class="card"><h3>Bütçe Yönetimi</h3><p>Toplam Bütçe: ' . number_format($budgetTotal, 2) . ' ₺ | Toplam Gider: ' . number_format($totalExpense, 2) . ' ₺ | Ödenen: ' . number_format($paidExpense, 2) . ' ₺</p>';
        echo '<form method="post">' . hiddenAction('add_expense') . hiddenEvent($eventId) . '<div class="grid">';
        echo inputText('Kategori', 'category', true) . inputText('Tedarikçi', 'vendor') . inputNumber('Tutar', 'amount', true) . '<label>Ödendi <input type="checkbox" name="paid"></label>';
        echo '</div><button type="submit">Gider Ekle</button></form>';
        echo renderTable($expenses, ['category' => 'Kategori', 'vendor' => 'Tedarikçi', 'amount' => 'Tutar', 'paid' => 'Ödendi']);
        echo '</div>';
    }

    if ($action === 'vendors' || $action === 'dashboard') {
        echo '<div class="card"><h3>Tedarikçi Yönetimi</h3><form method="post">' . hiddenAction('add_vendor') . hiddenEvent($eventId) . '<div class="grid">';
        echo inputText('Firma', 'company_name', true) . inputText('Yetkili', 'contact_name') . inputText('Telefon', 'contact_phone') . inputText('Hizmet', 'service_type', true);
        echo selectField('Sözleşme', 'agreement_status', ['Teklif Alındı', 'Görüşmede', 'Sözleşme İmzalandı']);
        echo '</div><button type="submit">Tedarikçi Ekle</button></form>';
        echo renderTable($vendors, ['company_name' => 'Firma', 'contact_name' => 'Yetkili', 'contact_phone' => 'Telefon', 'service_type' => 'Hizmet', 'agreement_status' => 'Sözleşme']);
        echo '</div>';
    }

    echo '</main></body></html>';
}

function fetchByEvent(PDO $db, string $table, int $eventId): array
{
    $stmt = $db->prepare("SELECT * FROM {$table} WHERE event_id = :event_id ORDER BY id DESC");
    $stmt->execute([':event_id' => $eventId]);

    return $stmt->fetchAll();
}

function hiddenAction(string $action): string
{
    return '<input type="hidden" name="action" value="' . htmlspecialchars($action) . '">';
}

function hiddenEvent(int $eventId): string
{
    return '<input type="hidden" name="event_id" value="' . $eventId . '">';
}

function inputText(string $label, string $name, bool $required = false): string
{
    return '<label>' . htmlspecialchars($label) . '<input type="text" name="' . htmlspecialchars($name) . '" ' . ($required ? 'required' : '') . '></label>';
}

function inputNumber(string $label, string $name, bool $required = false): string
{
    return '<label>' . htmlspecialchars($label) . '<input type="number" step="0.01" name="' . htmlspecialchars($name) . '" ' . ($required ? 'required' : '') . '></label>';
}

function inputDate(string $label, string $name, bool $required = false): string
{
    return '<label>' . htmlspecialchars($label) . '<input type="date" name="' . htmlspecialchars($name) . '" ' . ($required ? 'required' : '') . '></label>';
}

function inputDateTime(string $label, string $name, bool $required = false): string
{
    return '<label>' . htmlspecialchars($label) . '<input type="datetime-local" name="' . htmlspecialchars($name) . '" ' . ($required ? 'required' : '') . '></label>';
}

function selectField(string $label, string $name, array $options): string
{
    $html = '<label>' . htmlspecialchars($label) . '<select name="' . htmlspecialchars($name) . '">';
    foreach ($options as $option) {
        $html .= '<option value="' . htmlspecialchars($option) . '">' . htmlspecialchars($option) . '</option>';
    }

    return $html . '</select></label>';
}

function renderTable(array $rows, array $columns): string
{
    if (!$rows) {
        return '<p>Henüz kayıt yok.</p>';
    }

    $html = '<table><thead><tr>';
    foreach ($columns as $label) {
        $html .= '<th>' . htmlspecialchars($label) . '</th>';
    }
    $html .= '</tr></thead><tbody>';

    foreach ($rows as $row) {
        $html .= '<tr>';
        foreach (array_keys($columns) as $key) {
            $value = $row[$key] ?? '';
            if ($key === 'paid') {
                $value = ((int)$value === 1) ? 'Evet' : 'Hayır';
            }
            $html .= '<td>' . htmlspecialchars((string)$value) . '</td>';
        }
        $html .= '</tr>';
    }

    return $html . '</tbody></table>';
}
