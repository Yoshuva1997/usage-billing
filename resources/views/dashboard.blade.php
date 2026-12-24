<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Merchant dashboard</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font: 15px/1.5 system-ui, sans-serif; color: #1f2937; background: #f8fafc; }
        header { background: #1e293b; color: #fff; padding: 14px 24px; display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; }
        h1 { font-size: 18px; margin: 0; }
        h2 { font-size: 15px; margin: 0 0 10px; }
        form { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        input, button { font: inherit; padding: 5px 10px; border: 1px solid #94a3b8; border-radius: 4px; }
        input[type=number] { width: 80px; }
        button { background: #2563eb; border-color: #2563eb; color: #fff; cursor: pointer; }
        main { max-width: 1080px; margin: 0 auto; padding: 24px 16px; display: grid; gap: 20px; }
        .cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 16px; }
        .cards p { margin: 0; font-size: 20px; font-weight: 600; }
        .cards h2 { font-weight: 400; color: #475569; margin: 0 0 4px; }
        .columns { display: grid; grid-template-columns: 2fr 1fr; gap: 20px; align-items: start; }
        section { background: #fff; border: 1px solid #cbd5e1; border-radius: 6px; padding: 16px; min-width: 0; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 7px 6px; border-bottom: 1px solid #e2e8f0; }
        td.number, th.number { text-align: right; font-variant-numeric: tabular-nums; }
        ul { margin: 0; padding-left: 18px; }
        .risk { border-color: #dc2626; background: #fef2f2; }
        #error { color: #b91c1c; margin: 0; }
        svg { width: 100%; height: auto; display: block; }
        svg text { font-size: 11px; fill: #64748b; }
        @media (max-width: 760px) { .columns { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<header>
    <h1 id="title">Merchant dashboard</h1>
    <form id="login">
        <label>Merchant ID <input name="merchant" type="number" min="1" required></label>
        <label>API key <input name="key" type="password" autocomplete="off" required></label>
        <button>Load</button>
    </form>
</header>
<main>
    <p id="error" role="alert"></p>
    <div id="content" hidden>
        <div class="cards" style="margin-bottom: 20px">
            <section><h2>Current cycle usage</h2><p id="usage"></p></section>
            <section><h2>Projected overage revenue</h2><p id="overage"></p></section>
            <section><h2>Most used plan</h2><p id="plan"></p></section>
        </div>
        <div class="columns" style="margin-bottom: 20px">
            <section>
                <h2>Top 5 customers by usage this month</h2>
                <table>
                    <thead><tr><th>Customer</th><th class="number">Units</th><th class="number">% of cycle allowance</th></tr></thead>
                    <tbody id="top"></tbody>
                </table>
            </section>
            <section class="risk">
                <h2>Churn risk (usage down more than 50%)</h2>
                <ul id="churn"></ul>
            </section>
        </div>
        <div class="columns">
            <section>
                <h2>Daily usage, last 30 days</h2>
                <svg id="trend" viewBox="0 0 640 200" role="img" aria-label="Daily usage for the last 30 days"></svg>
            </section>
            <section>
                <h2>System status</h2>
                <ul>
                    <li>Plan cache: {{ config('cache.default') }}, TTL {{ config('billing.plan_cache_ttl') / 60 }} min</li>
                    <li>Aggregation: hourly, queued, {{ config('billing.aggregation_chunk') }} customers per job</li>
                    <li>Usage endpoint: {{ config('billing.usage_rate_limit') }} requests/min per merchant</li>
                </ul>
            </section>
        </div>
    </div>
</main>
<script>
    const $ = (id) => document.getElementById(id);
    const number = (n) => n.toLocaleString('en-IN');
    const rupees = (paise) => (paise / 100).toLocaleString('en-IN', { style: 'currency', currency: 'INR' });

    function element(tag, text, className = '') {
        const node = document.createElement(tag);
        node.textContent = text;
        node.className = className;
        return node;
    }

    function svg(tag, attributes, text = '') {
        const node = document.createElementNS('http://www.w3.org/2000/svg', tag);
        Object.entries(attributes).forEach(([name, value]) => node.setAttribute(name, value));
        node.textContent = text;
        return node;
    }

    function drawTrend(days) {
        const max = Math.max(1, ...days.map((d) => d.units));
        const x = (i) => 60 + i * (570 / (days.length - 1));
        const y = (units) => 170 - (units / max) * 150;

        $('trend').replaceChildren(
            ...[0, max / 2, max].flatMap((v) => [
                svg('line', { x1: 60, x2: 630, y1: y(v), y2: y(v), stroke: '#e2e8f0' }),
                svg('text', { x: 52, y: y(v) + 4, 'text-anchor': 'end' }, number(Math.round(v))),
            ]),
            svg('polyline', { points: days.map((d, i) => `${x(i)},${y(d.units)}`).join(' '), fill: 'none', stroke: '#2563eb', 'stroke-width': 2 }),
            ...days.map((d, i) => {
                const dot = svg('circle', { cx: x(i), cy: y(d.units), r: 7, fill: 'transparent' });
                dot.append(svg('title', {}, `${d.date}: ${number(d.units)} units`));
                return dot;
            }),
            svg('text', { x: 60, y: 192 }, days[0].date),
            svg('text', { x: 630, y: 192, 'text-anchor': 'end' }, days.at(-1).date),
        );
    }

    function render(data) {
        const cycle = data.current_cycle_usage;
        const plan = data.active_plans[0];

        $('title').textContent = `Merchant dashboard: ${data.merchant.name}`;
        $('usage').textContent = `${number(cycle.used_units)} / ${number(cycle.included_units)} units`;
        $('overage').textContent = rupees(data.projected_overage_revenue_paise);
        $('plan').textContent = plan ? `${plan.name} (${plan.billing_cycle})` : 'None';

        $('top').replaceChildren(...data.top_customers.map((c) => {
            const row = document.createElement('tr');
            row.append(
                element('td', c.name),
                element('td', number(c.units_this_month), 'number'),
                element('td', c.allowance_used_percent === null ? '-' : `${c.allowance_used_percent}%`, 'number'),
            );
            return row;
        }));

        $('churn').replaceChildren(...(data.churn_risk.length
            ? data.churn_risk.map((c) => element('li', `${c.name}: ${c.drop_percent}% drop`))
            : [element('li', 'None')]));

        drawTrend(data.daily_usage);
        $('content').hidden = false;
    }

    $('login').addEventListener('submit', async (event) => {
        event.preventDefault();
        const form = new FormData(event.target);
        $('error').textContent = '';

        try {
            const response = await fetch(`/merchants/${form.get('merchant')}/dashboard`, {
                headers: { Accept: 'application/json', Authorization: `Bearer ${form.get('key')}` },
            });
            const body = await response.json();
            if (!response.ok) throw new Error(body.message);
            render(body.data);
        } catch (error) {
            $('content').hidden = true;
            $('error').textContent = `Could not load the dashboard: ${error.message}`;
        }
    });
</script>
</body>
</html>
