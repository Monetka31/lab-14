<?php
// app/Models/WorkplaceRepository.php — модель проектов (таблица workplaces).

declare(strict_types=1);

namespace App\Models;

class WorkplaceRepository extends PgRepository
{
    protected string $table = 'workplaces';
    protected string $columns = 'id, title, description';
}
