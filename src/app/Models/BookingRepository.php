<?php
// app/Models/BookingRepository.php — модель задач (таблица bookings). Базовые операции унаследованы от PgRepository.

declare(strict_types=1);

namespace App\Models;

class BookingRepository extends PgRepository
{
    protected string $table = 'bookings';
    protected string $columns = 'id, workplace_id, title, description, status, priority, booking_date';

    // Задачи одного проекта
    public function byWorkplace(int $workplaceId): array
    {
        $stmt = $this->pdo()->prepare("SELECT {$this->columns} FROM bookings WHERE workplace_id = :workplace_id ORDER BY id");
        $stmt->execute(['workplace_id' => $workplaceId]);
        return $stmt->fetchAll();
    }

    // Страница списка задач и общее число подходящих задач.
    //   $status    — 'new', 'in_progress', 'done' или '' (любой)
    //   $workplaceId — номер проекта или null (любой)
    //   $q         — часть названия или '' (без поиска)
    //   $sort      — 'id', '-id', 'title', 'booking_date' (с «-» — по убыванию) или '' (по возрастанию номера)
    //   $limit, $offset — сколько строк взять и сколько пропустить (постраничный вывод)
    // Возвращает ['rows' => [...задачи страницы...], 'total' => число всех подходящих задач].
    // Два запроса к базе (строки и подсчёт) — именно из-за них список задач стоит кешировать.
    public function list(string $status, ?int $workplaceId, string $q, string $sort, int $limit = 100, int $offset = 0): array
    {
        $where = ' WHERE 1 = 1';
        $params = [];
        if ($status !== '') {
            $where .= ' AND status = :status';
            $params['status'] = $status;
        }
        if ($workplaceId !== null) {
            $where .= ' AND workplace_id = :workplace_id';
            $params['workplace_id'] = $workplaceId;
        }
        if ($q !== '') {
            // ILIKE — поиск без учёта регистра; знаки % и _ экранируем, чтобы они искались как обычные символы
            $where .= ' AND title COLLATE "und-x-icu" ILIKE :q';
            $params['q'] = '%' . addcslashes($q, '%_\\') . '%';
        }

        // Имя столбца в ORDER BY нельзя передать параметром, поэтому проверяем его по списку допустимых
        $field = ltrim($sort, '-');
        if (!in_array($field, ['id', 'title', 'booking_date'], true)) {
            $field = 'id';
        }
        $order = " ORDER BY $field " . (str_starts_with($sort, '-') ? 'DESC' : 'ASC') . ', id';

        $stmt = $this->pdo()->prepare("SELECT {$this->columns} FROM bookings" . $where . $order . ' LIMIT :limit OFFSET :offset');
        $stmt->execute($params + ['limit' => $limit, 'offset' => $offset]);
        $rows = $stmt->fetchAll();

        $stmt = $this->pdo()->prepare('SELECT COUNT(*) FROM bookings' . $where);
        $stmt->execute($params);

        return ['rows' => $rows, 'total' => (int) $stmt->fetchColumn()];
    }
}
