<?php

namespace App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Lecturer records as the contract's Lecturer schema shows them.
 *
 * The status filter is written as "aktif atau non_aktif" in the contract table; the
 * database stores AKTIF and NON_AKTIF. Both spellings are accepted and the stored
 * code is what the response carries.
 */
class LecturerService
{
    /**
     * @param  array{unitId?: string, status?: string, search?: string}  $filters
     */
    public function paginate(array $filters, int $page, int $limit): LengthAwarePaginator
    {
        $query = $this->rows();

        if (isset($filters['unitId'])) {
            $query->where('lecturers.lecturer_unit_id', $filters['unitId']);
        }

        if (isset($filters['status'])) {
            $query->where('lecturers.lecturer_status', strtoupper($filters['status']));
        }

        if (isset($filters['search'])) {
            $needle = '%'.$filters['search'].'%';

            $query->where(function (Builder $inner) use ($needle) {
                $inner->where('lecturers.lecturer_nidn', 'ilike', $needle)
                    ->orWhere('lecturers.lecturer_full_name', 'ilike', $needle);
            });
        }

        return $query
            ->orderBy('lecturers.lecturer_full_name')
            ->paginate(perPage: $limit, page: $page);
    }

    public function find(string $lecturerId): ?object
    {
        return $this->rows()->where('lecturers.lecturer_id', $lecturerId)->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(object $row): array
    {
        return [
            'lecturerId' => $row->lecturer_id,
            'nidn' => $row->lecturer_nidn,
            'fullName' => $row->lecturer_full_name,
            'unitId' => $row->lecturer_unit_id,
            'unitName' => $row->unit_name,
            'status' => $row->lecturer_status,
            'userId' => $row->lecturer_user_id,
        ];
    }

    private function rows(): Builder
    {
        return DB::table('lecturers')
            ->join('units', 'units.unit_id', '=', 'lecturers.lecturer_unit_id')
            ->select('lecturers.*', 'units.unit_name');
    }
}
