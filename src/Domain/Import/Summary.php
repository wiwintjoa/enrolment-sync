<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Import;

/**
 * Aggregated preview counts for a batch. Always reports every action (defaulting
 * to zero) so the UI and API can render stable, comparable summaries.
 */
final class Summary
{
    /** @var array<string, int> */
    private array $byAction = [];

    private int $total = 0;

    public function add(Action $action): void
    {
        $key = $action->value;
        $this->byAction[$key] = ($this->byAction[$key] ?? 0) + 1;
        $this->total++;
    }

    public function total(): int
    {
        return $this->total;
    }

    public function count(Action $action): int
    {
        return $this->byAction[$action->value] ?? 0;
    }

    /**
     * @return array{create:int,update:int,unchanged:int,skip:int,conflict:int,total:int}
     */
    public function toArray(): array
    {
        $out = [
            Action::Create->value => 0,
            Action::Update->value => 0,
            Action::Unchanged->value => 0,
            Action::Skip->value => 0,
            Action::Conflict->value => 0,
        ];
        foreach ($this->byAction as $action => $n) {
            $out[$action] = $n;
        }
        $out['total'] = $this->total;

        return $out;
    }

    /**
     * @param array<string, int> $row a totals JSONB value read back from the database
     */
    public static function fromArray(array $row): self
    {
        $s = new self();
        foreach ($row as $action => $n) {
            if ($action === 'total') {
                continue;
            }
            $case = Action::tryFrom((string) $action);
            if ($case !== null) {
                for ($i = 0; $i < (int) $n; $i++) {
                    $s->add($case);
                }
            }
        }

        return $s;
    }
}
