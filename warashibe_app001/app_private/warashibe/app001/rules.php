<?php
declare(strict_types=1);

const EXCLUSIONS = [
    'B02' => ['B01', 'no', '退職一時金なし'],
    'B03' => ['B01', 'no', '退職一時金なし'],
    'B04' => ['B01', 'no', '退職一時金なし'],
    'C02' => ['C01', 'not_covered', '勤務先経由の健康保険に加入しない'],
    'C03' => ['C01', 'not_covered', '勤務先経由の健康保険に加入しない'],
    'F07' => ['F06', 'no', '転勤・単身赴任ともにない'],
];

const STATES = ['K' => '確認済み', 'P' => '詳細確認が必要', 'U' => '未確認', 'N' => '対象外'];

const NOTICE_RULES = [
    'A04' => [['annual'], '年俸制と残業代の有無は別です。残業代の扱いを確認してください。'],
    'A05' => [['full', 'partial'], '固定残業代の対象時間を超えた分の扱いを確認してください。'],
    'A06' => [['full', 'partial'], '試用期間中と正式採用後の条件の差を確認してください。'],
    'A08' => [['full', 'partial'], '役職定年に伴う将来の給与変更条件を確認してください。'],
    'B03' => [null, '自己都合退職と定年退職で支給条件にどのような違いがあるか確認してください。'],
    'B05' => [['yes_full', 'yes_partial'], 'DBと退職一時金の関係を確認し、重複計上を避けてください。'],
    'B06' => [['yes_full', 'yes_partial'], 'DCと退職一時金の関係を確認し、重複計上を避けてください。'],
    'B08' => [['yes_full', 'yes_partial'], '持株会の拠出・奨励金と、株価の変動による影響を分けて確認してください。'],
    'C01' => [['not_covered'], '勤務先経由の健康保険の加入条件と、ご自身が加入する保険を確認してください。'],
    'C03' => [null, '法定給付と健康保険独自の付加給付を区別して確認してください。'],
    'C05' => [null, '会社の給与補償と傷病手当金等の公的給付を区別して確認してください。'],
    'D03' => [null, '残業に関する制度と配属予定部署の実際の運用を区別して確認してください。'],
    'F02' => [null, '評価制度と配属先での実際の評価の運用を区別して確認してください。'],
    'F06' => [['full', 'partial'], '勤務地の変更範囲・頻度や本人希望の扱いを確認してください。'],
    'F10' => [['partial', 'oral', 'unknown'], '書面と口頭説明を区別してください。差がある場合は、差異が解消されたかを別途確認してください。'],
];

function exclusionReason(string $id, array $answers): ?string
{
    if (!isset(EXCLUSIONS[$id])) {
        return null;
    }
    [$parent, $value, $reason] = EXCLUSIONS[$id];
    return ($answers[$parent] ?? null) === $value ? $reason : null;
}

function diagnose(array $answers, array $questions, array $groups): array
{
    foreach ($answers as $id => $answer) {
        if (!is_string($answer) || !isset($questions[$id]['options'][$answer])) {
            return ['error' => 'invalid_answers'];
        }
    }

    $missing = [];
    $counts = array_fill_keys(array_keys(STATES), 0);
    $groupCounts = array_fill_keys(array_keys($groups), $counts);
    $items = [];
    $notices = [];
    foreach ($questions as $id => $question) {
        $excluded = exclusionReason($id, $answers);
        $code = $answers[$id] ?? null;
        $points = $question['points'];
        if ($excluded !== null) {
            $label = '分岐により回答不要';
            $state = 'N';
            $reason = $excluded;
        } elseif ($code === null) {
            $missing[] = $id;
            continue;
        } else {
            [$label, $state] = $question['options'][$code];
            if ($id === 'A05') {
                $points = match ($code) {
                    'no_full', 'no_partial' => '通常の残業代の支給条件、計算方法',
                    'full', 'partial' => '固定残業代の金額、対象時間、超過分の扱い',
                    default => '固定残業代の有無。' . $points,
                };
            }
            $additional = $points . (str_ends_with($points, '。') ? '' : '。');
            $reason = match ($state) {
                'K' => '回答上、記載の項目を確認済み。',
                'N' => $label,
                default => '回答：' . $label . '。追加で確認する内容：' . $additional,
            };
            $limit = match (true) {
                $id === 'A04' => '確認済みの範囲は給与体系の種類です。',
                $id === 'A05' => '確認済みの範囲：' . $additional,
                $id === 'C01' => '確認済みの範囲は加入先の種類または勤務先経由の加入の有無です。',
                $id === 'A03' && $code === 'no' => '確認済みの範囲は定期昇給制度の有無です。給与改定の有無は別途確認してください。',
                $id === 'F10' => '書面と口頭説明に差がある場合は、差異が解消されたかを別途確認してください。',
                default => '',
            };
            if ($state === 'K') {
                $reason .= $limit;
            }
        }

        $counts[$state]++;
        $groupCounts[$question['group']][$state]++;
        $items[] = [
            'id' => $id,
            'question' => $question['question'],
            'answer' => $label,
            'state' => $state,
            'stateLabel' => STATES[$state],
            'reason' => $reason,
            'points' => $points,
        ];

        if ($state !== 'N' && isset(NOTICE_RULES[$id])) {
            [$trigger, $message] = NOTICE_RULES[$id];
            if ($trigger === null || in_array($code, $trigger, true)) {
                $notices[] = ['id' => $id, 'text' => $message];
            }
        }
        if (($answers['B01'] ?? null) === 'unknown' && $code === 'full'
            && in_array($id, ['B02', 'B03', 'B04'], true)) {
            $notices[] = [
                'id' => $id,
                'text' => 'この項目は確認済みですが、B01では退職一時金制度の有無が不明です。制度の有無と、確認した内容がご自身に適用されるかを確かめてください。',
            ];
        }
    }

    if ($missing !== []) {
        return ['error' => 'missing_answers', 'missing' => $missing];
    }

    return [
        'counts' => $counts,
        'groupCounts' => $groupCounts,
        'items' => $items,
        'notices' => $notices,
        'prompt' => buildPrompt($items, $notices),
    ];
}
