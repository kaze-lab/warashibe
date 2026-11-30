'use strict';

const element = id => document.getElementById(id);
const {groups, questions} = JSON.parse(element('app').dataset.questionnaire);
const groupIds = Object.keys(groups);
const states = {K: '確認済み', P: '詳細確認が必要', U: '未確認', N: '対象外'};
const answers = Object.create(null);
let step = 0;
let busy = false;

function make(tag, text, className) {
    const node = document.createElement(tag);
    if (text !== undefined) node.textContent = text;
    if (className) node.className = className;
    return node;
}

function show(page) {
    for (const id of ['intro', 'survey', 'result']) element(id).hidden = id !== page;
    element(page + '-title').focus();
    window.scrollTo(0, 0);
}

function applicable(question) {
    const rule = question.excludeWhen;
    return !rule || answers[rule[0]] !== rule[1];
}

function activeQuestions() {
    return questions.filter(question => question.group === groupIds[step] && applicable(question));
}

function updateQuestions() {
    for (const question of questions) {
        const field = element('field-' + question.id);
        const excluded = !applicable(question);
        if (excluded) {
            delete answers[question.id];
            if (field) {
                for (const input of field.querySelectorAll('input')) input.checked = false;
            }
        }
        if (field) field.hidden = excluded;
    }
    const current = activeQuestions();
    const count = current.filter(question => answers[question.id]).length;
    const excluded = questions.filter(question => !applicable(question));
    const answered = Object.keys(answers).length;
    const processed = answered + excluded.length;
    const groupExcluded = excluded.filter(question => question.group === groupIds[step]).length;
    element('progress').max = questions.length;
    element('progress').value = processed;
    element('processed').textContent =
        `全${questions.length}項目の処理状況 ${processed} / ${questions.length} 件（回答 ${answered} 件、分岐による対象外 ${excluded.length} 件）`;
    element('answered').textContent =
        `この分野の回答 ${count} / ${current.length} 件（分岐による対象外 ${groupExcluded} 件）`;

    const missing = current.filter(question => {
        const field = element('field-' + question.id);
        const unresolved = !answers[question.id] && field.dataset.incomplete === 'true';
        if (!unresolved) delete field.dataset.incomplete;
        element('missing-' + question.id).hidden = !unresolved;
        if (unresolved) field.setAttribute('aria-invalid', 'true');
        else field.removeAttribute('aria-invalid');
        return unresolved;
    });
    const error = missing.length
        ? '未回答の項目があります（' + missing.map(question => question.id).join('、') + '）。'
        : '';
    if (element('question-error').textContent !== error) element('question-error').textContent = error;
}

function fieldFor(question) {
    const field = make('fieldset');
    field.id = 'field-' + question.id;
    const hint = make('p', question.points, 'muted');
    hint.id = 'hint-' + question.id;
    const missing = make('p', '選択してください。', 'error');
    missing.hidden = true;
    missing.id = 'missing-' + question.id;
    field.append(make('legend', question.id + ' ' + question.question), hint, missing);
    field.setAttribute('aria-describedby', hint.id + ' ' + missing.id);

    for (const [value, label] of Object.entries(question.options)) {
        const input = make('input');
        input.type = 'radio';
        input.name = question.id;
        input.id = question.id + '-' + value;
        input.value = value;
        input.checked = answers[question.id] === value;
        const option = make('label', undefined, 'option');
        option.htmlFor = input.id;
        option.append(input, make('span', label));
        field.append(option);
    }
    return field;
}

function renderStep() {
    const group = groupIds[step];
    element('step').textContent = `分野 ${step + 1} / ${groupIds.length}`;
    element('survey-title').textContent = groups[group];
    element('questions').replaceChildren(...questions.filter(question => question.group === group).map(fieldFor));
    element('request-error').textContent = '';
    element('next').textContent = step === groupIds.length - 1 ? '診断結果を見る' : '次の分野へ';
    updateQuestions();
    show('survey');
}

function markMissing(ids) {
    for (const id of ids) element('field-' + id).dataset.incomplete = 'true';
    updateQuestions();
    const firstField = element('field-' + ids[0]);
    firstField.querySelector('input').focus({preventScroll: true});
    firstField.scrollIntoView({block: 'start'});
}

function setBusy(value) {
    busy = value;
    for (const control of element('question-form').elements) control.disabled = value;
    element('loading').textContent = value ? '診断しています…' : '';
}

async function submit(event) {
    event.preventDefault();
    if (busy) return;
    element('request-error').textContent = '';
    const isFinalStep = step === groupIds.length - 1;
    const candidates = isFinalStep ? questions.filter(applicable) : activeQuestions();
    const missing = candidates.filter(question => !answers[question.id]);
    if (missing.length) {
        const firstGroup = groupIds.indexOf(missing[0].group);
        if (step !== firstGroup) {
            step = firstGroup;
            renderStep();
        }
        markMissing(missing.filter(question => question.group === groupIds[step]).map(question => question.id));
        return;
    }
    if (!isFinalStep) {
        step++;
        renderStep();
        return;
    }

    setBusy(true);
    let serverMissing;
    const controller = new AbortController();
    const timeout = window.setTimeout(() => controller.abort(), 15000);
    try {
        const response = await fetch('diagnose.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({answers}),
            cache: 'no-store',
            signal: controller.signal,
        });
        const result = await response.json();
        if (response.status === 422 && result.error === 'missing_answers' && Array.isArray(result.missing)) {
            serverMissing = questions.filter(question => result.missing.includes(question.id) && applicable(question));
            if (serverMissing.length) return;
        }
        if (!response.ok) throw new Error('Diagnosis failed');
        renderResult(result);
        show('result');
    } catch {
        element('request-error').textContent = '診断結果を取得できませんでした。回答は保持されています。「診断結果を見る」から再試行できます。';
    } finally {
        window.clearTimeout(timeout);
        setBusy(false);
        if (serverMissing?.length) {
            step = groupIds.indexOf(serverMissing[0].group);
            renderStep();
            markMissing(serverMissing.filter(question => question.group === groupIds[step]).map(question => question.id));
        }
    }
}

function renderItem(item) {
    const article = make('article', undefined, 'result-item');
    article.append(
        make('h3', item.id + ' ' + item.question),
        make('p', item.stateLabel + '（' + item.state + '）', 'state'),
        make('p', item.state === 'P' || item.state === 'U' ? item.reason : '回答：' + item.answer),
    );
    if (item.state === 'K' || item.state === 'N') article.append(make('p', item.reason));
    if (item.state === 'K') article.append(make('p', '確認ポイント：' + item.points, 'muted'));
    return article;
}

function renderResult(result) {
    element('totals').replaceChildren(...Object.entries(states).map(([code, label]) => {
        const card = make('div');
        card.append(make('dt', label), make('dd', result.counts[code] + ' 件'));
        return card;
    }));
    element('state-legend').replaceChildren(...Object.entries(states).map(([code, label]) => {
        const item = make('li', undefined, 'state-key');
        item.append(make('span', '', 'state-color state-' + code), label);
        return item;
    }));
    element('group-counts').replaceChildren(...groupIds.map(id => {
        const card = make('div');
        const bar = make('div', undefined, 'stacked-bar');
        bar.setAttribute('aria-hidden', 'true');
        const counts = make('ul', undefined, 'state-counts');
        for (const [code, label] of Object.entries(states)) {
            const count = result.groupCounts[id][code];
            for (let i = 0; i < count; i++) bar.append(make('span', '', 'state-' + code));
            counts.append(make('li', label + ' ' + count + ' 件'));
        }
        card.append(make('h3', groups[id]), bar, counts);
        return card;
    }));
    const followups = result.items.filter(item => item.state === 'P' || item.state === 'U');
    element('followups').replaceChildren(...(followups.length ? followups.map(renderItem) : [make('p', '該当項目なし')]));
    const notices = result.notices.map(notice => make('li', notice.id + ' ' + notice.text));
    element('notices').replaceChildren(...(notices.length ? notices : [make('li', '追加注意事項なし')]));
    for (const [id, count] of [['followups', followups.length], ['notices', notices.length], ['all-items', result.items.length]]) {
        element(id + '-count').textContent = count;
        element(id + '-section').open = false;
    }
    element('all-items').replaceChildren(...groupIds.map(id => {
        const section = make('details');
        section.append(make('summary', groups[id]));
        for (const item of result.items.filter(item => item.id[0] === id)) section.append(renderItem(item));
        return section;
    }));
    element('prompt').value = result.prompt;
    element('copy-status').textContent = '';
}

function clearResult() {
    for (const id of ['totals', 'state-legend', 'group-counts', 'followups', 'notices', 'all-items', 'copy-status']) {
        element(id).replaceChildren();
    }
    element('prompt').value = '';
}

function reset() {
    if (!window.confirm('すべての回答と診断結果、AI相談用プロンプトを消去して最初からやり直しますか？')) return;
    for (const id of Object.keys(answers)) delete answers[id];
    clearResult();
    element('questions').replaceChildren();
    step = 0;
    show('intro');
}

element('start').addEventListener('click', renderStep);
element('start').disabled = false;
element('question-form').addEventListener('change', event => {
    if (event.target.type !== 'radio') return;
    answers[event.target.name] = event.target.value;
    updateQuestions();
});
element('question-form').addEventListener('submit', submit);
element('back').addEventListener('click', () => {
    if (step === 0) show('intro');
    else {
        step--;
        renderStep();
    }
});
element('edit').addEventListener('click', () => {
    clearResult();
    step = 0;
    renderStep();
});
element('survey-reset').addEventListener('click', reset);
element('result-reset').addEventListener('click', reset);
element('copy').addEventListener('click', async () => {
    const prompt = element('prompt');
    const text = prompt.value;
    try {
        await navigator.clipboard.writeText(text);
        if (prompt.value === text) element('copy-status').textContent = 'プロンプトをコピーしました。';
    } catch {
        if (prompt.value !== text) return;
        prompt.focus();
        prompt.select();
        element('copy-status').textContent = '自動コピーできませんでした。選択した文章を端末のコピー操作でコピーしてください。';
    }
});
