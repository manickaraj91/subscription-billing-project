import { useEffect, useState } from "react";
import { api } from "../../api/client.js";
import TrendChart from "../../components/TrendChart.jsx";

export default function MerchantDashboard() {
    const [d, setD] = useState(null);
    const [error, setError] = useState("");

    const load = () => {
        setError("");
        api("/merchant/dashboard")
            .then((r) => setD(r.data))
            .catch((e) => setError(e.message));
    };

    useEffect(load, []);

    if (error) return <p className="error">{error}</p>;
    if (!d) return <p>Loading…</p>;

    const cycle = d.current_cycle;
    const planEntries = Object.entries(d.plan_counts || {});

    return (
        <>
            <div className="toolbar">
                <h1>Dashboard</h1>
                <button className="secondary" onClick={load}>
                    Refresh
                </button>
                <span className="muted">
                    As of {new Date(d.as_of).toLocaleString()} · day{" "}
                    {d.month.days_elapsed} of {d.month.days_in_month}
                </span>
            </div>

            <div className="grid3">
                <div className="card stat accent-blue">
                    <div className="label">Current cycle usage</div>
                    <div className="value">
                        {cycle.used.toLocaleString()} /{" "}
                        {cycle.allowance.toLocaleString()} units
                    </div>
                    <div className="hint">
                        {cycle.percent}% of allowance, subscribed customers
                    </div>
                </div>

                <div className="card stat accent-amber">
                    <div className="label">Projected overage revenue</div>
                    <div className="value">{d.projected_overage.amount}</div>
                    <div className="hint">
                        {d.projected_overage.customers_over_allowance}{" "}
                        customer(s) over allowance
                    </div>
                </div>

                <div className="card stat accent-green">
                    <div className="label">Active plans</div>
                    <div className="value">
                        {planEntries
                            .map(([code, n]) => `${code} ×${n}`)
                            .join(" · ") || "None"}
                    </div>
                    <div className="hint">
                        {d.current_plans.length} active subscription(s)
                    </div>
                </div>
            </div>

            <div className="split">
                <div>
                    <div className="card">
                        <h2>Top 5 customers by usage (this cycle)</h2>
                        <table>
                            <thead>
                                <tr>
                                    <th>Customer</th>
                                    <th>Usage</th>
                                    <th>% of allowance</th>
                                </tr>
                            </thead>
                            <tbody>
                                {d.top_customers.map((row, i) => (
                                    <tr key={row.customer?.external_id ?? i}>
                                        <td>{row.customer?.name ?? "—"}</td>
                                        <td>{row.usage.toLocaleString()}</td>
                                        <td>
                                            {row.percent_of_allowance !==
                                            null ? (
                                                <div className="inline">
                                                    <div
                                                        className={`bar ${row.percent_of_allowance > 100 ? "over" : row.percent_of_allowance >= 80 ? "warn" : ""}`}
                                                    >
                                                        <span
                                                            style={{
                                                                width: `${Math.min(row.percent_of_allowance, 100)}%`,
                                                            }}
                                                        />
                                                    </div>
                                                    <span>
                                                        {
                                                            row.percent_of_allowance
                                                        }
                                                        %
                                                    </span>
                                                </div>
                                            ) : (
                                                "—"
                                            )}
                                        </td>
                                    </tr>
                                ))}
                                {d.top_customers.length === 0 && (
                                    <tr>
                                        <td colSpan={3} className="muted">
                                            No usage yet this month.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    <div className="card">
                        <h2>Daily usage, last 30 days</h2>
                        <TrendChart data={d.daily_trend} />
                    </div>
                </div>

                <div>
                    <div className="card alert">
                        <h2>
                            Churn risk (usage down over 50% month-over-month)
                        </h2>
                        {d.usage_drops.length === 0 ? (
                            <p className="muted">No drops detected.</p>
                        ) : (
                            <ul>
                                {d.usage_drops.map((r, i) => (
                                    <li key={r.customer?.external_id ?? i}>
                                        {r.customer?.name ?? "—"}:{" "}
                                        {r.previous_window.toLocaleString()} →{" "}
                                        {r.current.toLocaleString()}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    <div className="card info">
                        <h2>System status</h2>
                        <ul>
                            <li>
                                Plan cache: Redis, 1 hour TTL, cleared on plan
                                change
                            </li>
                            <li>
                                Nightly aggregation: queued, 5,000 events per
                                chunk
                            </li>
                            <li>
                                Usage endpoint: rate-limited, 600 requests/min
                                per merchant
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </>
    );
}
