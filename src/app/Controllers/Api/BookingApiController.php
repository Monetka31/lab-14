<?php
// app/Controllers/Api/BookingApiController.php — REST API ресурса «задачи» (/api/bookings).
// Все адреса API защищены входом (public/index.php); удалять задачи может только руководитель.

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Events;
use App\Jobs\Jobs;
use App\Models\CachedBookingRepository;
use App\Models\WorkplaceRepository;
use App\Models\BookingRepository;
use PDOException;

final class BookingApiController
{
    private BookingRepository $bookings;
    private WorkplaceRepository $workplaces;

    public function __construct()
    {
        $this->bookings = new CachedBookingRepository();          // задачи с кешем (вместо обычного BookingRepository)
        $this->workplaces = new WorkplaceRepository();
    }

    // GET /api/bookings  или  GET /api/bookings?status=done&workplace_id=1&q=форма&sort=-id&limit=50&offset=100
    //   status, workplace_id — фильтры; q — поиск по названию; sort — сортировка (id, title, booking_date; «-» — по убыванию);
    //   limit (по умолчанию 100, не больше 500) и offset — постраничный вывод. Общее число задач — в заголовке X-Total-Count.
    public function index(): void
    {
        $status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
        $workplaceId = is_string($_GET['workplace_id'] ?? null) && $_GET['workplace_id'] !== '' ? (int) $_GET['workplace_id'] : null;
        $q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $sort = is_string($_GET['sort'] ?? null) ? $_GET['sort'] : '';
        $limit = is_string($_GET['limit'] ?? null) && ctype_digit($_GET['limit']) ? min(max((int) $_GET['limit'], 1), 500) : 100;
        $offset = is_string($_GET['offset'] ?? null) && ctype_digit($_GET['offset']) ? (int) $_GET['offset'] : 0;

        $result = $this->bookings->list($status, $workplaceId, $q, $sort, $limit, $offset);
        header('X-Total-Count: ' . $result['total']);
        json_response($result['rows']);
    }

    // GET /api/bookings/5
    public function show(string $id): void
    {
        $booking = $this->bookings->find((int) $id);
        if ($booking === null) {
            json_error('Бронирование не найдено', 404);
        }
        json_response($booking);
    }

    // POST /api/bookings
    public function store(): void
    {
        $data = json_input();
        $data += ['description' => '', 'status' => 'new', 'priority' => 'medium'];   // значения по умолчанию

        $errors = $this->validate($data);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        
try {
            $booking = $this->bookings->add($this->clean($data));
        } catch (PDOException $error) {
            $this->handleWriteError($error);
        }
        Events::log('booking_created', 'Создано бронирование «' . $booking['title'] . '»', [
            'entity_type' => 'booking',
            'entity_id'   => $booking['id'],
            'details'     => ['workplace_id' => $booking['workplace_id'], 'title' => $booking['title'], 'booking_date' => $booking['booking_date']],
        ]);
        Jobs::dispatch('search_index', ['booking_id' => $booking['id']]);
        header('Location: /api/bookings/' . $booking['id']);
        json_response($booking, 201);
    }

    // PUT или PATCH /api/bookings/5
    public function update(string $id): void
    {
        $booking = $this->bookings->find((int) $id);
        if ($booking === null) {
            json_error('Бронирование не найдено', 404);
        }

        $data = array_merge($booking, json_input());
        $errors = $this->validate($data);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        
try {
            $updated = $this->bookings->update($booking['id'], $this->clean($data));
        } catch (PDOException $error) {
            $this->handleWriteError($error);
        }
        if ($updated === null) {
            json_error('Бронирование не найдено', 404);
        }

        if ($updated['status'] !== $booking['status']) {          // уведомляем только о смене статуса, а не о любой правке
            $actor = current_user();
            $jobId = Jobs::dispatch('notification', [          // в очередь кладём только нужное: номера и тексты, а не целые записи
                'booking_id'    => $updated['id'],
                'title'      => $updated['title'],
                'old_status' => $booking['status'],
                'new_status' => $updated['status'],
                'actor_id'   => $actor['id'],
                'actor_name' => $actor['name'],
            ]);
            if ($jobId !== null) {
                header('X-Job-Id: ' . $jobId);                 // номер задачи в очереди: удобно искать в журнале воркера
            }
        }

        $changed = [];                                                            // какие поля изменились
        foreach (['workplace_id', 'title', 'description', 'status', 'priority', 'booking_date'] as $field) {
            if (($booking[$field] ?? null) != ($updated[$field] ?? null)) {
                $changed[] = $field;
            }
        }
        Events::log('booking_updated', 'Изменено бронирование №' . $updated['id'] . ' (' . ($changed ? implode(', ', $changed) : 'без изменений') . ')', [
            'entity_type' => 'booking',
            'entity_id'   => $updated['id'],
            'details'     => ['changed' => $changed, 'status' => [$booking['status'], $updated['status']], 'workplace_id' => $updated['workplace_id'], 'booking_date' => $updated['booking_date']],
        ]);

        if ($changed !== []) {
            Jobs::dispatch('search_index', ['booking_id' => $updated['id']]);
        }
        json_response($updated);
    }

    // DELETE /api/bookings/5 — только руководитель (manager)
    public function destroy(string $id): void
    {
        require_role('manager');                           // другая роль — ответ 403
        $booking = $this->bookings->find((int) $id);             // название нужно для журнала: после удаления его уже не найти
        if (!$this->bookings->delete((int) $id)) {
            json_error('Бронирование не найдено', 404);
        }
        Events::log('booking_deleted', 'Отменено бронирование №' . (int) $id . ($booking ? ' «' . $booking['title'] . '»' : ''), [
            'entity_type' => 'booking',
            'entity_id'   => (int) $id,
            'details'     => ['title' => $booking['title'] ?? null, 'workplace_id' => $booking['workplace_id'] ?? null, 'booking_date' => $booking['booking_date'] ?? null],
        ]);
        Jobs::dispatch('search_index', ['booking_id' => (int) $id]);
        no_content();
    }

    // Оставляет только известные поля (лишние, присланные клиентом, отбрасываются)
    private function handleWriteError(PDOException $error): never
    {
        if ($error->getCode() === '23505') {
            json_error('Рабочее место уже занято на эту дату', 409);
        }
        throw $error;
    }

    private function clean(array $data): array
    {
        return [
            'workplace_id'  => (int) $data['workplace_id'],
            'title'       => trim($data['title']),
            'description' => trim((string) ($data['description'] ?? '')),
            'status'      => $data['status'],
            'priority'    => $data['priority'],
            'booking_date'    => $data['booking_date'],
        ];
    }

    // Проверка данных: массив ошибок «поле => сообщение»
    private function validate(array $data): array
    {
        $errors = [];
        if (!is_string($data['title'] ?? null) || mb_strlen(trim($data['title'])) < 3) {
            $errors['title'] = 'Название — не короче 3 символов';
        }
        if (isset($data['description']) && (!is_string($data['description']) || mb_strlen($data['description']) > 1000)) {
            $errors['description'] = 'Описание — строка не длиннее 1000 символов';
        }
        if (!is_int($data['workplace_id'] ?? null) || $this->workplaces->find($data['workplace_id']) === null) {
            $errors['workplace_id'] = 'Рабочего места с таким номером нет';
        }
        if (!in_array($data['status'] ?? null, ['new', 'in_progress', 'done'], true)) {
            $errors['status'] = 'Статус: new, in_progress или done';
        }
        if (!in_array($data['priority'] ?? null, ['low', 'medium', 'high'], true)) {
            $errors['priority'] = 'Приоритет: low, medium или high';
        }
        $due = $data['booking_date'] ?? null;
        if (!is_string($due) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $due, $date) || !checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
            $errors['booking_date'] = 'Укажите дату в формате ГГГГ-ММ-ДД';
        }
        return $errors;
    }
}
