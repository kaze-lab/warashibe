<?php
declare(strict_types=1);

function buildPrompt(array $items, array $notices): string
{
    $blocks = [];
    foreach ($items as $item) {
        $lines = [
            "{$item['id']} {$item['question']}",
            "回答：{$item['answer']}",
            "状態：{$item['stateLabel']}（{$item['state']}）",
            "確認結果：{$item['reason']}",
        ];
        if ($item['state'] === 'K') {
            $lines[] = "参考の確認ポイント：{$item['points']}";
        }
        $blocks[] = implode("\n", $lines);
    }

    $answers = implode("\n\n", $blocks);
    $cautions = $notices === []
        ? '追加注意事項なし'
        : implode("\n", array_map(static fn ($notice) => "{$notice['id']} {$notice['text']}", $notices));

    return <<<TEXT
私は転職先の待遇を確認しています。以下は私の回答に基づく確認状況であり、企業の待遇の優劣や法的適正性を判定した結果ではありません。

【確認状況】
$answers

【注意事項】
$cautions

【相談したいこと】
1. 未確認・詳細確認が必要な項目を整理し、何をどの資料で確認するか示してください。
2. 人事担当者に聞ける具体的で失礼のない質問文を作ってください。
3. 確認済みの項目でも、追加確認が重要なら理由を説明してください。
4. 制度の有無、利用条件、実際の運用を区別してください。
5. 私の状況に関して追加情報が必要なら、推測せず質問してください。個人名、会社名、機密情報は求めないでください。
6. 日本の制度や法令に言及する場合は最新の公的情報を確認し、確認できない場合は明示してください。
7. 追加確認事項を重要度順に整理し、採用条件を承諾する前に優先して確認すべき事項と、それ以外の事項を分けてください。
転職可否や企業の優劣は断定しないでください。退職金や生涯収入を根拠なく試算しないでください。制度の重複計上を避けてください。
未確認・詳細確認が必要な設問は省略せず、設問IDを付けて整理してください。関連項目はまとめても構いません。
TEXT;
}
