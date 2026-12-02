<?php

namespace App\Validations;

use App\Models\Config;
use App\Models\Reservation;
use App\Models\Restriction;

class ReservationsValidator
{
    private $firstDate;

    private $secondDate;

    private $terraceTimesPerSeason;

    private $seasonDuration;

    private $IsRegisterOpen;

    private $houseId;

    private $dateToReserve;

    private $errors = [];

    private $restrictions;

    public function __construct($houseId, $dateToReserve)
    {
        $this->houseId = $houseId;

        $this->dateToReserve = $dateToReserve;

        $config = Config::all();

        $this->terraceTimesPerSeason = $config->filter(function ($value) {
            return $value->slug == 'ttps';
        })->first()->setting;

        $this->seasonDuration = $config->filter(function ($value) {
            return $value->slug == 'sd';
        })->first()->setting;

        $this->IsRegisterOpen = $config->filter(function ($value) {
            return $value->slug == 'iro';
        })->first()->setting;

        $this->restrictions = Restriction::where('house_id', $this->houseId)
            ->where('block_date_end', '>=', date('Y-m-d 12:00:00'))
            ->where('is_active', 1)
            ->get();
    }

    public function validate(bool $forWaitlist = false)
    {
        if (!$this->houseId) {
            $this->errors[] = 'No se te ha asignado un domicilio';
            return $this->errors;
        }

        foreach ($this->restrictions as $restriction) {
            if (date('Y-m-d', strtotime($this->dateToReserve)) >= date('Y-m-d', strtotime($restriction->block_date_start)) && date('Y-m-d', strtotime($this->dateToReserve)) <= date('Y-m-d', strtotime($restriction->block_date_end))) {
                $this->errors[] = 'Tienes un bloqueo activo, podras reservar a partir del ' . date('Y-m-d', strtotime($restriction->block_date_end)) . ' por la razón: ' . $restriction->reason;
                break;
            }
        }

        [$firstMonthOfSeason, $lastMonthOfSeason] = $this->monthsRange();

        $this->firstDate = date('Y') . '-' . $firstMonthOfSeason . '-01';

        $this->secondDate = date('Y') . '-' . $lastMonthOfSeason . '-31';

        $activeReservations = $this->getApprovedReservationsByMonth();

        if ($activeReservations->count() >= $this->terraceTimesPerSeason) {
            $this->errors[] = 'Ya alcanzaste el límite de reservaciones permitidas para ' . $this->periodDescription($firstMonthOfSeason, $lastMonthOfSeason);
        }

        $pendingReservations = $this->getPendingsReservationsByMonth();

        if ($pendingReservations->count() > 0) {
            $this->errors[] = 'Ya tienes una reserva pendiente de aprobación';
        }

        if (!$this->IsRegisterOpen) {
            $this->errors[] = 'El registro del salón está cerrado';
        }

        if (date('Y', strtotime($this->dateToReserve)) != date('Y')) {
            $this->errors[] = 'Solo se puede reservar para el año actual';
        }
        
        if (date('Y-m-d', strtotime($this->dateToReserve)) < date('Y-m-d')) {
            $this->errors[] = 'No se puede reservar para fechas anteriores a hoy';
        }

        if (!$this->isInRange()) {
            $months = $this->seasonDuration == 1 ? $this->getMonthName($firstMonthOfSeason) : $this->getMonthName($firstMonthOfSeason) . ' - ' . $this->getMonthName($lastMonthOfSeason);
            $this->errors[] = 'Solo se puede reservar en el rango de fechas (' . $months . ')';
        }

        if (!$forWaitlist && !$this->isAvailable()) {
            $this->errors[] = 'Ya hay una reserva para esta fecha';
        }

        return $this->errors;
    }

    public function currentSeasonRequestCount(): int
    {
        [$firstMonth, $lastMonth] = $this->monthsRange();
        $year = date('Y');
        $start = sprintf('%s-%02d-01 00:00:00', $year, $firstMonth);
        $end = date('Y-m-t 23:59:59', strtotime(sprintf('%s-%02d-01', $year, $lastMonth)));

        return Reservation::where('house_id', $this->houseId)
            ->whereBetween('reservation_date', [$start, $end])
            ->count();
    }

    public function validateAdmin(){
        if (!$this->houseId) {
            $this->errors[] = 'No se te ha asignado un domicilio';
            return $this->errors;
        }

        [$firstMonthOfSeason, $lastMonthOfSeason] = $this->monthsRange();

        $this->firstDate = date('Y') . '-' . $firstMonthOfSeason . '-01';

        $this->secondDate = date('Y') . '-' . $lastMonthOfSeason . '-31';

        $pendingReservations = $this->getPendingsReservationsByMonth();

        if ($pendingReservations->count() > 0) {
            $this->errors[] = 'Reserva pendiente de aprobación de este domicilio, rechace la reserva pendiente para poder aprobar esta';
        }
        
        if (date('Y-m-d', strtotime($this->dateToReserve)) < date('Y-m-d')) {
            $this->errors[] = 'No se puede reservar para fechas anteriores a hoy';
        }

        if (!$this->isAvailable()) {
            $this->errors[] = 'Ya hay una reserva para esta fecha';
        }

        if ($this->existPendingAproval()) {
            $this->errors[] = 'Ya hay una reserva pendiente de aprobación para esta fecha';
        }

        return $this->errors;
    }

    public static function currentPeriod(?int $seasonDuration = null): array
    {
        if ($seasonDuration === null) {
            $setting = Config::where('slug', 'sd')->value('setting');
            $seasonDuration = $setting !== null ? (int) $setting : 1;
        }

        [$firstMonth, $lastMonth] = self::monthsRangeForDuration($seasonDuration);
        $year = date('Y');
        $start = sprintf('%s-%02d-01 00:00:00', $year, $firstMonth);
        $end = date('Y-m-t 23:59:59', strtotime(sprintf('%s-%02d-01', $year, $lastMonth)));
        $label = $firstMonth === $lastMonth
            ? self::monthName($firstMonth) . ' ' . $year
            : self::monthName($firstMonth) . ' - ' . self::monthName($lastMonth) . ' ' . $year;

        return [
            'start' => $start,
            'end' => $end,
            'label' => $label,
        ];
    }

    private function monthsRange()
    {
        return self::monthsRangeForDuration((int) $this->seasonDuration);
    }

    private static function monthsRangeForDuration(int $seasonDuration): array
    {
        $actualMonth = (int) date('m');

        switch ($seasonDuration) {
            case 12:
                return [1, 12];

            case 6:
                return $actualMonth <= 6 ? [1, 6] : [7, 12];

            case 4:
                if ($actualMonth <= 4) {
                    return [1, 4];
                }
                if ($actualMonth <= 8) {
                    return [5, 8];
                }

                return [9, 12];

            case 3:
                if ($actualMonth <= 3) {
                    return [1, 3];
                }
                if ($actualMonth <= 6) {
                    return [4, 6];
                }
                if ($actualMonth <= 9) {
                    return [7, 9];
                }

                return [10, 12];

            case 2:
                if ($actualMonth <= 2) {
                    return [1, 2];
                }
                if ($actualMonth <= 4) {
                    return [3, 4];
                }
                if ($actualMonth <= 6) {
                    return [5, 6];
                }
                if ($actualMonth <= 8) {
                    return [7, 8];
                }
                if ($actualMonth <= 10) {
                    return [9, 10];
                }

                return [11, 12];

            default:
                return [$actualMonth, $actualMonth];
        }
    }

    private function getApprovedReservationsByMonth()
    {
        return Reservation::where('house_id', $this->houseId)
            ->whereBetween('reservation_date', [$this->firstDate, $this->secondDate])
            ->where('is_approved', 1)
            ->get();
    }

    private function getPendingsReservationsByMonth()
    {
        return Reservation::where('house_id', $this->houseId)
            ->whereBetween('reservation_date', [$this->firstDate, $this->secondDate])
            ->where('is_approved', 0)
            ->where('is_visible', 1)
            ->get();
    }

    private function isInRange()
    {
        return date('Y-m-d', strtotime($this->dateToReserve)) >= date('Y-m-d', strtotime($this->firstDate)) && date('Y-m-d', strtotime($this->dateToReserve)) <= date('Y-m-d', strtotime($this->secondDate));
    }

    private function periodDescription(int $firstMonth, int $lastMonth): string
    {
        $duration = (int) $this->seasonDuration;
        $labels = [
            1 => 'este mes',
            2 => 'este bimestre',
            3 => 'este trimestre',
            4 => 'este cuatrimestre',
            6 => 'este semestre',
            12 => 'este año',
        ];

        $periodName = $labels[$duration] ?? 'este periodo';

        if ($duration === 12) {
            return $periodName . ' (' . date('Y') . ')';
        }

        $months = $firstMonth === $lastMonth
            ? $this->getMonthName($firstMonth)
            : $this->getMonthName($firstMonth) . ' - ' . $this->getMonthName($lastMonth);

        return $periodName . ' (' . $months . ')';
    }

    private function getMonthName($month)
    {
        return self::monthName((int) $month);
    }

    private static function monthName(int $month): string
    {
        $months = [
            1 => 'Enero',
            2 => 'Febrero',
            3 => 'Marzo',
            4 => 'Abril',
            5 => 'Mayo',
            6 => 'Junio',
            7 => 'Julio',
            8 => 'Agosto',
            9 => 'Septiembre',
            10 => 'Octubre',
            11 => 'Noviembre',
            12 => 'Diciembre'
        ];
        return $months[$month];
    }

    private function isAvailable()
    {
        return Reservation::where('reservation_date', date('Y-m-d 12:00:00', strtotime($this->dateToReserve)))
            ->where('is_approved', 1)
            ->count() == 0;
    }

    private function existPendingAproval()
    {
        return Reservation::where('reservation_date', date('Y-m-d 12:00:00', strtotime($this->dateToReserve)))
            ->where('is_approved', 0)
            ->count() > 0;
    }
}
