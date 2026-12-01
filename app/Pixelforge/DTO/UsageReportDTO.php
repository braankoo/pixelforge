<?php

namespace App\Pixelforge\DTO;

final readonly class UsageReportDTO
{
    /**
     * @param  array<string, UsageDayDTO>  $days
     */
    public function __construct(
        public string $startDate,
        public string $endDate,
        public array $days,
        public UsageDayDTO $total,
    ) {}

    public static function fromArray(array $data): self
    {
        $days = [];
        foreach (Payload::array($data, 'data') as $day) {
            $day = UsageDayDTO::fromArray($day);
            $days[$day->date] = $day;
        }

        return new self(
            startDate: Payload::string($data, 'start_date'),
            endDate: Payload::string($data, 'end_date'),
            days: $days,
            total: UsageDayDTO::fromArray(Payload::array($data, 'total')),
        );
    }

    public function day(string $date): ?UsageDayDTO
    {
        return $this->days[$date] ?? null;
    }
}
