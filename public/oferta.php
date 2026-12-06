<?php
require __DIR__ . '/start.php';
require __DIR__ . '/rezerwacje_funkcje.php';

$id = (int) ($_GET['id'] ?? 0);
$kategoria = (int) ($_GET['kategoria'] ?? 0);

$dzien = null;
$data_tekst = (string) ($_GET['data'] ?? '');
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $data_tekst)) {
    $d = DateTime::createFromFormat('Y-m-d', $data_tekst);
    if ($d && $d->format('Y-m-d') === $data_tekst) {
        $dzien = $d;
    }
}

naglowek('Oferta sprzętu', $user ?? null);

// Szczegóły jednego sprzętu (dane z widoku v_equipment_offer)
if ($id > 0) {
    $s = $pdo->prepare('SELECT * FROM v_equipment_offer WHERE id = ?');
    $s->execute([$id]);
    $q = $s->fetch(PDO::FETCH_ASSOC);

    if (!$q) {
        echo '<p class="blad">Nie znaleziono takiego sprzętu.</p>';
    } else {
        echo '<h2>' . h($q['name']) . '</h2>';
        echo '<p>Kategoria: ' . h($q['category_name']) . '</p>';
        echo '<p>' . h($q['description'] ?? '') . '</p>';
        echo '<p>Cena za dobę: <strong>' . zl((float) $q['daily_price']) . '</strong>, kaucja: ' . zl((float) $q['deposit']) . '</p>';
        if ((int) $q['employees_count'] > 0) {
            echo '<p>Dostępność: sprzęt można zarezerwować.</p>';
            if (($user['role'] ?? '') === 'client') {
                echo '<p><a href="rezerwuj.php?sprzet=' . (int) $q['id'] . '">Zarezerwuj</a></p>';
            } elseif (!$user) {
                echo '<p>Aby zarezerwować, <a href="index.php?strona=logowanie">zaloguj się</a> jako klient.</p>';
            }
        } else {
            echo '<p>Dostępność: chwilowo brak pracownika obsługującego ten sprzęt.</p>';
        }
    }
    echo '<p><a href="oferta.php">Wróć do oferty</a></p>';
    stopka();
    exit;
}

// Filtry: kategoria i dostępność w wybranym dniu (kalendarz)
$kategorie = $pdo->query('SELECT id, name FROM equipment_categories ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
echo '<form method="get" class="filtry"><label>Kategoria <select name="kategoria"><option value="0">Wszystkie</option>';
foreach ($kategorie as $k) {
    $zaznaczona = $kategoria === (int) $k['id'] ? ' selected' : '';
    echo '<option value="' . (int) $k['id'] . '"' . $zaznaczona . '>' . h($k['name']) . '</option>';
}
echo '</select></label>';
echo '<label>Dostępne w dniu <input type="date" name="data" min="' . date('Y-m-d') . '" value="' . h($dzien ? $dzien->format('Y-m-d') : '') . '"></label>';
echo '<button type="submit">Filtruj</button> <a href="oferta.php">Wyczyść</a></form>';

$sql = 'SELECT o.* FROM v_equipment_offer o WHERE 1 = 1';
$param = [];
if ($kategoria > 0) {
    $sql .= ' AND o.category_id = ?';
    $param[] = $kategoria;
}
if ($dzien) {
    // pracownik obsługujący sprzęt pracuje w ten dzień tygodnia
    $sql .= ' AND EXISTS (SELECT 1 FROM employee_equipment ee
                 JOIN employees e ON e.id = ee.employee_id
                 JOIN users u ON u.id = e.user_id
                 JOIN employee_availabilty a ON a.employee_id = e.id
                 WHERE ee.equipment_id = o.id AND e.active = 1 AND u.active = 1 AND a.day_of_week = ?)';
    $param[] = (int) $dzien->format('w');
    // sprzęt nie jest zajęty w tym dniu
    $sql .= " AND NOT EXISTS (SELECT 1 FROM reservations r
                 WHERE r.equipment_id = o.id AND r.status IN ('oczekujaca', 'potwierdzona')
                   AND r.rental_start < ? AND r.rental_end > ?)";
    $nastepny = (clone $dzien)->modify('+1 day');
    $param[] = $nastepny->format('Y-m-d 00:00:00');
    $param[] = $dzien->format('Y-m-d 00:00:00');
}
$sql .= ' ORDER BY o.category_name, o.name';
$s = $pdo->prepare($sql);
$s->execute($param);
$lista = $s->fetchAll(PDO::FETCH_ASSOC);

if (!$lista) {
    echo '<p>Brak sprzętu spełniającego wybrane kryteria.</p>';
} else {
    echo '<div class="tabela"><table><tr><th>Sprzęt</th><th>Kategoria</th><th>Cena za dobę</th><th>Kaucja</th><th>Dostępność</th><th></th></tr>';
    foreach ($lista as $q) {
        $dostepnosc = (int) $q['employees_count'] > 0 ? ($dzien ? 'Wolny w tym dniu' : 'Do rezerwacji') : 'Brak pracownika';
        echo '<tr><td>' . h($q['name']) . '</td><td>' . h($q['category_name']) . '</td><td>' . zl((float) $q['daily_price'])
            . '</td><td>' . zl((float) $q['deposit']) . '</td><td>' . h($dostepnosc)
            . '</td><td><a href="oferta.php?id=' . (int) $q['id'] . '">Szczegóły</a>'
            . (($user['role'] ?? '') === 'client' && (int) $q['employees_count'] > 0 ? ' <a href="rezerwuj.php?sprzet=' . (int) $q['id'] . '">Zarezerwuj</a>' : '')
            . '</td></tr>';
    }
    echo '</table></div>';
}
stopka();