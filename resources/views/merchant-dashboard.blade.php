<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Merchant Billing Dashboard</title>
    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            padding: 30px;
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            color: #202938;
        }

        .container { max-width: 1300px; margin: auto; }
        h1 { margin-bottom: 5px; }
        .subtitle { color: #667085; margin-bottom: 25px; }

        .toolbar {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }

        input, button {
            padding: 11px;
            border: 1px solid #d0d5dd;
            border-radius: 6px;
        }

        input { flex: 1; min-width: 0; }

        button {
            background: #175cd3;
            color: white;
            cursor: pointer;
            border: 0;
        }

        button:disabled { opacity: .6; cursor: wait; }

        .cards {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-bottom: 25px;
        }

        .card, .panel {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 1px 4px #00000012;
        }

        .card-label { color: #667085; font-size: 14px; }
        .card-value { font-size: 25px; font-weight: bold; margin-top: 12px; }

        .grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }

        .table-wrap { overflow-x: auto; }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
            font-size: 14px;
        }

        th, td {
            padding: 12px 8px;
            text-align: left;
            border-bottom: 1px solid #eaecf0;
        }

        th { background: #f9fafb; }

        .bar {
            background: #e4e7ec;
            height: 9px;
            border-radius: 10px;
            overflow: hidden;
            margin-top: 5px;
        }

        .bar span {
            display: block;
            height: 100%;
            background: #175cd3;
        }

        .danger { color: #d92d20; font-weight: bold; }
        .message { margin: 15px 0; color: #d92d20; }

        @media(max-width: 850px) {
            .cards { grid-template-columns: repeat(2, 1fr); }
            .grid { grid-template-columns: 1fr; }
        }

        @media(max-width: 500px) {
            body { padding: 15px; }
            .cards { grid-template-columns: 1fr; }
            .toolbar { flex-wrap: wrap; }
            .toolbar input { width: 100%; }
        }
    </style>
</head>

<body>
<div class="container">

    <h1>Merchant Dashboard</h1>
    <p class="subtitle">Subscription billing and usage monitoring</p>

    <div class="toolbar">
        <input id="apiKey" type="password" value="demo-key"
               placeholder="Enter merchant API key">

        <input id="merchantId" type="number" min="1" value="1"
               placeholder="Merchant ID" style="max-width:130px">

        <button id="loadButton" onclick="loadDashboard()">
            Load Dashboard
        </button>
    </div>

    <div id="message" class="message"></div>

    <div class="cards">
        <div class="card">
            <div class="card-label">Current Cycle Usage (current plans)</div>
            <div class="card-value" id="cycleUsage">-</div>
        </div>

        <div class="card">
            <div class="card-label">Active Plan</div>
            <div class="card-value" id="activePlans">-</div>
        </div>

        <div class="card">
            <div class="card-label">Total Customers</div>
            <div class="card-value" id="totalCustomers">-</div>
        </div>

        <div class="card">
            <div class="card-label">Active Subscriptions</div>
            <div class="card-value" id="activeSubscriptions">-</div>
        </div>

        <div class="card">
            <div class="card-label">Churn Risk Customers</div>
            <div class="card-value" id="churnCount">-</div>
        </div>

        <div class="card">
            <div class="card-label">Projected Overage</div>
            <div class="card-value" id="projectedOverage">-</div>
        </div>
    </div>

    <div class="grid">
        <div class="panel">
            <h3>Top 5 Customers by Usage</h3>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr><th>Customer</th><th>Usage Units</th><th>% of Allowance</th></tr>
                    </thead>
                    <tbody id="topCustomers"></tbody>
                </table>
            </div>
        </div>

        <div class="panel">
            <h3>Churn Risk</h3>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Previous</th>
                        <th>Current</th>
                        <th>Drop</th>
                    </tr>
                    </thead>
                    <tbody id="churnCustomers"></tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="panel" style="margin-bottom:20px">
        <h3>Customer Plan and Usage</h3>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Customer</th>
                    <th>Active Plan</th>
                    <th>Used</th>
                    <th>Allowance to Date</th>
                    <th>Usage %</th>
                    <th>Remaining</th>
                </tr>
                </thead>
                <tbody id="customerMetrics"></tbody>
            </table>
        </div>
    </div>

    <div class="panel" style="margin-bottom:20px">
        <h3>Daily Usage Trend (last 30 days)</h3>
        <svg id="trendChart" viewBox="0 0 600 160" width="100%" role="img" aria-label="Daily usage line chart"></svg>
    </div>

    <div class="panel" style="margin-bottom:20px">
        <h3>System Status (informational)</h3>
        <p>Plan pricing cache: 10 minute TTL</p>
        <p>Aggregation job: queued, hourly, 500 customers per chunk</p>
        <p>Usage endpoint: 120 requests per minute per API key</p>
    </div>

    <div class="panel">
        <h3>Daily Usage - Last 30 Days</h3>
        <div class="table-wrap">
            <table>
                <thead>
                <tr><th>Date</th><th>Total Units</th></tr>
                </thead>
                <tbody id="dailyTrend"></tbody>
            </table>
        </div>
    </div>

</div>

<script>
function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, c => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    }[c]));
}

function allowancePercent(data, customer) {
    const m = toArray(data.customer_metrics).find(x => x.customer_id == customer.id);
    const included = m ? numberValue(m.included_units) : 0;
    return included ? Math.round(numberValue(customer.units) / included * 100) + '%' : '-';
}

function renderExtras(data) {
    const metrics = toArray(data.customer_metrics);
    const total = key => metrics.reduce((sum, m) => sum + numberValue(m[key]), 0);
    document.getElementById('cycleUsage').textContent =
        total('used_units').toLocaleString() + ' / ' + total('included_units').toLocaleString() + ' units';

    const plans = {};
    metrics.forEach(m => {
        const name = `${m.active_plan} (${m.billing_cycle})`;
        plans[name] = (plans[name] || 0) + 1;
    });
    document.getElementById('activePlans').textContent =
        Object.entries(plans).map(([name, count]) => `${name}: ${count}`).join(', ') || '-';

    const days = toArray(data.daily_trend);
    const max = Math.max(1, ...days.map(d => numberValue(d.units)));
    const points = days.map((d, i) =>
        `${10 + i * 580 / Math.max(1, days.length - 1)},${140 - numberValue(d.units) / max * 120}`);
    document.getElementById('trendChart').innerHTML = days.length
        ? `<polyline fill="none" stroke="#175cd3" stroke-width="2" points="${points.join(' ')}"/>
           <text x="10" y="12" font-size="11">max ${max.toLocaleString()} units</text>
           <text x="10" y="156" font-size="11">${escapeHtml(days[0].usage_date)}</text>
           <text x="590" y="156" font-size="11" text-anchor="end">${escapeHtml(days[days.length - 1].usage_date)}</text>`
        : '';
}

// Supports arrays, objects, null and undefined.
function toArray(value) {
    if (Array.isArray(value)) {
        return value;
    }

    if (value && typeof value === 'object') {
        return Object.values(value);
    }

    return [];
}

function numberValue(value) {
    const number = Number(value);
    return Number.isFinite(number) ? number : 0;
}

function loadEmptyTables() {
    document.getElementById('topCustomers').innerHTML =
        '<tr><td colspan="2">No usage found</td></tr>';

    document.getElementById('churnCustomers').innerHTML =
        '<tr><td colspan="4">No churn risk found</td></tr>';

    document.getElementById('customerMetrics').innerHTML =
        '<tr><td colspan="6">No active subscriptions</td></tr>';

    document.getElementById('dailyTrend').innerHTML =
        '<tr><td colspan="2">No daily usage found</td></tr>';
}

async function loadDashboard() {
    const message = document.getElementById('message');
    const button = document.getElementById('loadButton');

    const apiKey = document.getElementById('apiKey').value.trim();
    const merchantId = document.getElementById('merchantId').value;

    if (!apiKey || !merchantId || Number(merchantId) < 1) {
        message.textContent = 'Please enter a valid API key and merchant ID.';
        return;
    }

    message.textContent = 'Loading dashboard...';
    button.disabled = true;

    try {
        const response = await fetch(
            `/api/merchants/${encodeURIComponent(merchantId)}/dashboard`,
            {
                headers: {
                    'Accept': 'application/json',
                    'X-Api-Key': apiKey
                }
            }
        );

        const data = await response.json();

        if (!response.ok) {
            throw new Error(
                data.message || `Request failed (${response.status})`
            );
        }

        renderDashboard(data);
        message.textContent = '';

    } catch (error) {
        message.textContent = error.message;
        console.error('Dashboard loading error:', error);

    } finally {
        button.disabled = false;
    }
}

function renderDashboard(data) {
    const summary = data.summary || {};

    // Summary cards
    document.getElementById('totalCustomers').textContent =
        numberValue(summary.total_customers);

    document.getElementById('activeSubscriptions').textContent =
        numberValue(summary.active_subscriptions);

    document.getElementById('churnCount').textContent =
        numberValue(summary.churn_risk_count);

    document.getElementById('projectedOverage').textContent =
        '₹' + (numberValue(summary.projected_overage_paise) / 100)
            .toFixed(2);

    // Top 5 customers
    const topCustomers = toArray(data.top_customers);

    document.getElementById('topCustomers').innerHTML =
        topCustomers.map(customer => `
            <tr>
                <td>${escapeHtml(customer.name)}</td>
                <td>${numberValue(customer.units).toLocaleString()}</td>
                <td>${allowancePercent(data, customer)}</td>
            </tr>
        `).join('') ||
        '<tr><td colspan="3">No usage found</td></tr>';

    // Churn risk
    const churnCustomers = toArray(data.churn_risk);

    document.getElementById('churnCustomers').innerHTML =
        churnCustomers.map(customer => `
            <tr>
                <td>${escapeHtml(customer.customer_name)}</td>
                <td>${numberValue(customer.previous_units).toLocaleString()}</td>
                <td>${numberValue(customer.current_units).toLocaleString()}</td>
                <td class="danger">
                    ${numberValue(customer.drop_percentage)}%
                </td>
            </tr>
        `).join('') ||
        '<tr><td colspan="4">No churn risk found</td></tr>';

    // Customer plan and usage
    const customerMetrics = toArray(data.customer_metrics);

    document.getElementById('customerMetrics').innerHTML =
        customerMetrics.map(customer => {
            const percentage = numberValue(customer.usage_percentage);
            const barWidth = Math.min(100, Math.max(0, percentage));

            return `
                <tr>
                    <td>${escapeHtml(customer.customer_name)}</td>
                    <td>${escapeHtml(customer.active_plan)}</td>
                    <td>${numberValue(customer.used_units).toLocaleString()}</td>
                    <td>${numberValue(customer.allowance_to_date).toLocaleString()}</td>
                    <td>
                        ${percentage.toFixed(2)}%
                        <div class="bar">
                            <span style="width:${barWidth}%"></span>
                        </div>
                    </td>
                    <td>${numberValue(customer.remaining_units).toLocaleString()}</td>
                </tr>
            `;
        }).join('') ||
        '<tr><td colspan="6">No active subscriptions</td></tr>';

    // Daily usage
    const dailyTrend = toArray(data.daily_trend);

    document.getElementById('dailyTrend').innerHTML =
        dailyTrend.map(day => `
            <tr>
                <td>${escapeHtml(day.usage_date)}</td>
                <td>${numberValue(day.units).toLocaleString()}</td>
            </tr>
        `).join('') ||
        '<tr><td colspan="2">No daily usage found</td></tr>';

    renderExtras(data);
    console.log('Dashboard data loaded:', data);
}

// Initial dashboard load
loadDashboard();
</script>

</body>
</html>