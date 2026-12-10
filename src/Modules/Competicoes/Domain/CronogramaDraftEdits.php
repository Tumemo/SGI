<?php

declare(strict_types=1);

namespace App\Modules\Competicoes\Domain;

use DateTimeImmutable;
use InvalidArgumentException;

final class CronogramaDraftEdits
{
    /**
     * @param array<string,mixed> $draft
     * @param list<array<string,mixed>> $edits
     * @return list<array<string,mixed>>
     */
    public static function apply(array $draft, array $edits): array
    {
        $items = $draft['compromissos'];
        $positions = [];
        foreach ($items as $index => $item) {
            $positions[$item['id_modalidade'] . ':' . $item['chave_tag']] = $index;
        }

        $moved = [];
        foreach ($edits as $edit) {
            $modality = filter_var($edit['id_modalidade'] ?? null, FILTER_VALIDATE_INT);
            $local = filter_var($edit['id_local'] ?? null, FILTER_VALIDATE_INT);
            $tag = $edit['chave_tag'] ?? null;
            $date = $edit['data_compromisso'] ?? null;
            $start = $edit['inicio_compromisso'] ?? null;
            if ($modality <= 0 || $local <= 0 || !is_string($tag) || !is_string($date) || !is_string($start) || count($edit) !== 5) {
                throw new InvalidArgumentException('Informe a partida, a data, o horário de início e o local do ajuste.');
            }
            $key = $modality . ':' . $tag;
            if (!isset($positions[$key]) || isset($moved[$key])) {
                throw new InvalidArgumentException('Compromisso não encontrado no rascunho ou informado mais de uma vez.');
            }
            if (preg_match('/^\d{2}:\d{2}$/D', $start) === 1) {
                $start .= ':00';
            }
            $value = $date . ' ' . $start;
            if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $value) !== 1) {
                throw new InvalidArgumentException('Data ou horário inválido para o compromisso.');
            }
            $begin = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
            if ($begin === false || $begin->format('Y-m-d H:i:s') !== $value) {
                throw new InvalidArgumentException('Data ou horário inválido para o compromisso.');
            }

            $index = $positions[$key];
            $item = $items[$index];
            $duration = self::at($item, 'termino')->getTimestamp() - self::at($item, 'inicio')->getTimestamp();
            $finish = $begin->modify('+' . $duration . ' seconds');
            $window = $draft['janela'];
            if ($date < $window['data_inicio'] || $date > $window['data_fim'] || $start < $window['hora_inicio']
                || $finish->format('Y-m-d') !== $date || $finish->format('H:i:s') > $window['hora_fim']) {
                throw new InvalidArgumentException('O compromisso ficaria fora da janela usada para gerar o rascunho.');
            }

            $items[$index] = array_replace($item, [
                'data_compromisso' => $date,
                'inicio_compromisso' => $start,
                'termino_compromisso' => $finish->format('H:i:s'),
                'id_local' => $local,
            ]);
            $moved[$key] = true;
        }

        if ($moved !== []) {
            self::assertPhaseOrder($draft['nos'], $items, $positions, $moved, $draft['descansos']);
        }
        return $items;
    }

    /** @param list<array<string,mixed>> $nodes @param list<array<string,mixed>> $items */
    private static function assertPhaseOrder(array $nodes, array $items, array $positions, array $moved, array $rests): void
    {
        $originsByNode = [];
        foreach ($nodes as $node) {
            $originsByNode[$node['id_modalidade'] . ':' . $node['chave_tag']] = array_values(array_filter([
                $node['origem_a_tag'] ?? null,
                $node['origem_b_tag'] ?? null,
            ]));
        }

        foreach ($items as $item) {
            $modality = $item['id_modalidade'];
            $key = $modality . ':' . $item['chave_tag'];
            $origins = $originsByNode[$key];
            while ($origins !== []) {
                $origin = $modality . ':' . array_pop($origins);
                if (!isset($positions[$origin])) {
                    array_push($origins, ...($originsByNode[$origin] ?? []));
                    continue;
                }
                if (!isset($moved[$key]) && !isset($moved[$origin])) {
                    continue;
                }
                $previous = $items[$positions[$origin]];
                $earliest = self::at($previous, 'termino')->modify('+' . ($rests[$modality] ?? 0) . ' minutes');
                if (self::at($item, 'inicio') < $earliest) {
                    throw new InvalidArgumentException(sprintf(
                        'O descanso mínimo entre as fases exige que a partida seguinte comece a partir de %s.',
                        $earliest->format('d/m/Y H:i'),
                    ));
                }
            }
        }
    }

    private static function at(array $item, string $field): DateTimeImmutable
    {
        return new DateTimeImmutable($item['data_compromisso'] . ' ' . $item[$field . '_compromisso']);
    }
}
