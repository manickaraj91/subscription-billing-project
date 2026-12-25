import { useState } from "react";
import TrendChart from "./TrendChart.jsx";
import InvoicePanel from "./InvoicePanel.jsx";

export default function CustomerOverview({
    data,
    invoiceBasePath,
    month,
    onMonthChange,
    title,
}) {
    const [openInvoice, setOpenInvoice] = useState(null);
    const u = data.usage;
    const s = data.subscription;

    return (
        <>
            <div className="toolbar">
                <div>
                    <h1>{title ?? data.customer.name}</h1>
                    <div className="muted">
                        {data.customer.email} · {data.customer.external_id}
                    </div>
                </div>
                <label style={{ marginLeft: "auto" }}>
                    Month
                    <input
                        type="month"
                        value={month}
                        onChange={(e) => onMonthChange(e.target.value)}
                    />
                </label>
            </div>

            <div className="grid3">
                <div className="card stat accent-green">
                    <div className="label">Subscription</div>
                    <div className="value">{s ? s.plan_name : "None"}</div>
                    <div className="hint">
                        {s
                            ? `${s.base_price} per month · ${s.included_units.toLocaleString()} units included`
                            : "No active subscription"}
                    </div>
                </div>

                <div className="card stat accent-blue">
                    <div className="label">Usage this month (closed days)</div>
                    <div className="value">
                        {u.total.toLocaleString()}
                        {u.allowance !== null
                            ? ` / ${u.allowance.toLocaleString()}`
                            : ""}
                    </div>
                    <div className="hint">
                        {u.percent !== null
                            ? `${u.percent}% of allowance`
                            : "No allowance"}
                    </div>
                </div>

                <div className="card stat accent-amber">
                    <div className="label">Invoices</div>
                    <div className="value">{data.invoices.length}</div>
                    <div className="hint">
                        {data.invoices[0]
                            ? `Latest: ${data.invoices[0].invoice_number}`
                            : "None yet"}
                    </div>
                </div>
            </div>

            <div className="card">
                <h2>Daily usage</h2>
                <TrendChart data={u.daily} />
            </div>

            <div className="card">
                <h2>Invoices</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Invoice</th>
                            <th>Period</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        {data.invoices.map((inv) => (
                            <tr key={inv.id}>
                                <td>{inv.invoice_number}</td>
                                <td>
                                    {inv.period_start} to {inv.period_end}
                                </td>
                                <td>
                                    {inv.currency} {inv.total}
                                </td>
                                <td>{inv.status}</td>
                                <td>
                                    <button
                                        className="secondary"
                                        onClick={() => setOpenInvoice(inv.id)}
                                    >
                                        View
                                    </button>
                                </td>
                            </tr>
                        ))}
                        {data.invoices.length === 0 && (
                            <tr>
                                <td colSpan={5} className="muted">
                                    No invoices yet.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>

            {openInvoice && (
                <InvoicePanel
                    basePath={invoiceBasePath}
                    id={openInvoice}
                    onClose={() => setOpenInvoice(null)}
                />
            )}
        </>
    );
}
