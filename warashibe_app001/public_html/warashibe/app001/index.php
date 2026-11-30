<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '0');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'");

try {
    $private = dirname(__DIR__, 3) . '/app_private/warashibe/app001';
    require $private . '/questions.php';
    require $private . '/rules.php';
    $publicQuestions = [];
    foreach ($questions as $id => $question) {
        $question['points'] = $questionHints[$id];
        unset($question['glossary']);
        $question['options'] = array_map(static fn ($option) => $option[0], $question['options']);
        if (isset(EXCLUSIONS[$id])) {
            $question['excludeWhen'] = array_slice(EXCLUSIONS[$id], 0, 2);
        }
        $publicQuestions[] = $question;
    }
    $data = htmlspecialchars(
        json_encode(['groups' => $groups, 'questions' => $publicQuestions], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
} catch (Throwable) {
    error_log('app001: questionnaire could not be loaded');
    http_response_code(500);
    echo '診断画面を表示できません。時間をおいてもう一度お試しください。';
    exit;
}
?>
<!doctype html>
<html lang="ja">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>待遇診断｜転職わらしべ長者</title>
  <link rel="stylesheet" href="assets/style.css?v=<?= hash_file('sha256', __DIR__ . '/assets/style.css') ?>">
  <script src="assets/app.js" defer></script>
</head>
<body>
<main id="app" data-questionnaire="<?= $data ?>">
  <header class="site-header">
    <img class="site-character" src="assets/warashibe-character.jpg" alt="" width="64" height="64">
    <p>転職わらしべ長者</p>
    <a class="site-note" href="https://note.com/ten_warashibe" target="_blank" rel="noopener noreferrer">note</a>
  </header>
  <section id="intro" class="panel" aria-labelledby="intro-title">
    <h1 id="intro-title" tabindex="-1">転職先の待遇診断</h1>
    <img class="intro-visual" src="assets/warashibe-guide.png" alt="内定前に確認すべき待遇を6分野・51項目でチェック" width="1672" height="941">
    <p class="lead">年収だけで転職先を選んでいませんか？</p>
    <p>内定を承諾する前に、転職先1社の待遇について確認できたことと、追加で聞いておきたいことを整理できます。</p>
    <ul>
      <li>給与の内訳から働き方まで、6分野・全51問を選択式でチェック</li>
      <li>確認が足りない項目を洗い出し、勤務先への質問を整理</li>
      <li>診断結果をもとに、AIに相談するときに使えるプロンプトを生成</li>
    </ul>
    <button type="button" class="primary" id="start" disabled>診断を始める</button>
    <section class="result-section muted" aria-labelledby="intro-notices-title">
      <h2 id="intro-notices-title">ご利用前の注意事項</h2>
      <p>氏名・会社名・具体的な金額・機密情報は入力しないでください。</p>
      <p>回答はこのページを開いている間だけ保持します。診断時にサーバーで処理しますが、アプリは回答を保存しません。ページを再読み込みしたり、タブを閉じたりすると消えます。</p>
      <p>回答は自己申告に基づきます。制度の実在、法令適合性、企業の優劣、転職の成否は判定せず、将来収入や退職金額の試算も行いません。最終的な条件は勤務先・書面等でご確認ください。</p>
    </section>
    <noscript><p>診断にはJavaScriptが必要です。</p></noscript>
  </section>
  <section id="survey" class="panel" aria-labelledby="survey-title" hidden>
    <p id="step"></p>
    <h1 id="survey-title" tabindex="-1"></h1>
    <div role="status">
      <p id="processed"></p>
      <p id="answered"></p>
    </div>
    <progress id="progress" aria-labelledby="processed"></progress>
    <p id="question-error" class="error" role="alert"></p>
    <form id="question-form" autocomplete="off" novalidate>
      <div id="questions"></div>
      <div class="survey-navigation">
        <button type="button" id="back">戻る</button>
        <button type="submit" class="primary" id="next">次の分野へ</button>
      </div>
      <button type="button" id="survey-reset">最初からやり直す</button>
      <p id="request-error" class="error" role="alert"></p>
      <p id="loading" role="status"></p>
    </form>
  </section>
  <section id="result" class="panel" aria-labelledby="result-title" hidden>
    <h1 id="result-title" tabindex="-1">診断結果</h1>
    <p>回答に基づく確認状況です。対象外の項目も全51問の件数内訳に表示します。</p>
    <dl id="totals" class="totals"></dl>
    <section class="result-section">
      <h2>AI相談用プロンプト</h2>
      <p>診断結果をもとに、待遇について外部AIに相談するための文章です。コピーした文章は、ご自身で外部AIに貼り付けてください。入力データの扱いはサービスごとに異なり、AIの回答には誤りが含まれる場合があります。</p>
      <button type="button" class="primary" id="copy">プロンプトをコピー</button>
      <p id="copy-status" role="status"></p>
    </section>
    <section class="result-section">
      <h2>分野別の確認状況</h2>
      <ul id="state-legend" class="state-legend" aria-label="判定の凡例"></ul>
      <div id="group-counts" class="group-counts"></div>
    </section>
    <details id="followups-section" class="result-section">
      <summary>追加で確認する項目（<span id="followups-count"></span>件）</summary>
      <div id="followups"></div>
    </details>
    <details id="notices-section" class="result-section">
      <summary>注意事項（<span id="notices-count"></span>件）</summary>
      <ul id="notices"></ul>
    </details>
    <details id="all-items-section" class="result-section">
      <summary>全51問の確認状況（<span id="all-items-count"></span>件）</summary>
      <div id="all-items"></div>
    </details>
    <section class="result-section">
      <h2><label for="prompt">AI相談用プロンプトの全文</label></h2>
      <p>下の欄から文章を選択して手動でコピーできます。</p>
      <textarea id="prompt" readonly rows="12" spellcheck="false"></textarea>
    </section>
    <div class="actions">
      <button type="button" id="edit">回答を修正する</button>
      <button type="button" id="result-reset">最初からやり直す</button>
    </div>
  </section>
</main>
</body>
</html>
