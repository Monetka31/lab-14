<?php
// app/Controllers/Api/WorkplaceApiController.php — REST API ресурса «проекты» (/api/workplaces).
// Читать проекты может любой вошедший участник, создавать, изменять и удалять — только руководитель.

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Events;
use App\Jobs\Jobs;
use App\Models\CachedWorkplaceRepository;
use App\Models\WorkplaceRepository;
use App\Models\BookingRepository;
use PDOException;

final class WorkplaceApiController
{
    private WorkplaceRepository $workplaces;
    private BookingRepository $bookings;

    public function __construct()
    {
        $this->workplaces = new CachedWorkplaceRepository();    // проекты с кешем (вместо обычного WorkplaceRepository)
        $this->bookings = new BookingRepository();
    }

    // GET /api/workplaces
    public function index(): void
    {
        json_response($this->workplaces->all());
    }

    // GET /api/workplaces/2
    public function show(string $id): void
    {
        $workplace = $this->workplaces->find((int) $id);
        if ($workplace === null) {
            json_error('Рабочее место не найдено', 404);
        }
        json_response($workplace);
    }

    // GET /api/workplaces/2/bookings — вложенный ресурс: задачи проекта
    public function bookings(string $id): void
    {
        if ($this->workplaces->find((int) $id) === null) {
            json_error('Рабочее место не найдено', 404);
        }
        json_response($this->bookings->byWorkplace((int) $id));
    }

    // POST /api/workplaces
    public function store(): void
    {
        require_role('manager');
        $data = json_input();
        $errors = $this->validate($data);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        $workplace = $this->workplaces->add($this->clean($data));
        Events::log('workplace_created', 'Добавлено рабочее место «' . $workplace['title'] . '»', ['entity_type' => 'workplace', 'entity_id' => $workplace['id'], 'details' => ['title' => $workplace['title']]]);
        header('Location: /api/workplaces/' . $workplace['id']);
        json_response($workplace, 201);
    }

    // PUT или PATCH /api/workplaces/2
    public function update(string $id): void
    {
        require_role('manager');
        $workplace = $this->workplaces->find((int) $id);
        if ($workplace === null) {
            json_error('Рабочее место не найдено', 404);
        }

        $data = array_merge($workplace, json_input());
        $errors = $this->validate($data);
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        $updated = $this->workplaces->update($workplace['id'], $this->clean($data));
        if ($updated === null) {
            json_error('Рабочее место не найдено', 404);
        }
        Events::log('workplace_updated', 'Изменено рабочее место №' . $updated['id'], ['entity_type' => 'workplace', 'entity_id' => $updated['id'], 'details' => ['title' => $updated['title']]]);
        if ($updated['title'] !== $workplace['title']) {
            Jobs::dispatch('search_index', ['workplace_id' => $updated['id']]);
        }
        json_response($updated);
    }

    // DELETE /api/workplaces/2
    public function destroy(string $id): void
    {
        require_role('manager');
        $workplace = $this->workplaces->find((int) $id);
        if ($workplace === null) {
            json_error('Рабочее место не найдено', 404);
        }
        try {
            if (!$this->workplaces->delete((int) $id)) {
                json_error('Рабочее место не найдено', 404);
            }
        } catch (PDOException $error) {
            if ($error->getCode() === '23503') {
                json_error('Нельзя удалить рабочее место с бронированиями', 409);
            }
            throw $error;
        }
        Events::log('workplace_deleted', 'Удалено рабочее место №' . (int) $id . ' «' . $workplace['title'] . '»', ['entity_type' => 'workplace', 'entity_id' => (int) $id, 'details' => ['title' => $workplace['title']]]);
        no_content();
    }

    private function clean(array $data): array
    {
        return [
            'title'       => trim($data['title']),
            'description' => trim((string) ($data['description'] ?? '')),
        ];
    }

    private function validate(array $data): array
    {
        $errors = [];
        if (!is_string($data['title'] ?? null) || mb_strlen(trim($data['title'])) < 3) {
            $errors['title'] = 'Название — не короче 3 символов';
        }
        if (isset($data['description']) && !is_string($data['description'])) {
            $errors['description'] = 'Описание должно быть строкой';
        }
        return $errors;
    }
}
