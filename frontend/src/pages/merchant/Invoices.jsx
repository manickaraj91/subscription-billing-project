import { useEffect, useState } from "react";
import { api, errorText } from "../../api/client.js";
import InvoicePanel from "../../components/InvoicePanel.jsx";

// Previous UTC calendar month, the usual billing period.
const lastMonth = () => {
    const d = new Date();
    d.setUTCDate(1);
    d.setUTCMonth(d.getUTCMonth() - 1);
    return d.toISOString().slice(0, 7);
};

export default function Invoices() {
    const [rows, setRows] = useState([]);
    const [month, setMonth] = useState(lastMonth());
    const [result, setResult] = useState(null);
    const [openId, setOpenId] = useState(null);
    const [error, setError] = useState("");
    const [busy, setBusy] = useState(false);

    const load = () =>
        api("/merchant/invoices")
            .then((r) => setRows(r.data))
            .catch((e) => setError(errorText(e)));

    useEffect(() => {
        load();
    }, []);

    const generate = async (e) => {
        e.preventDefault();
        setError("");
        setResult(null);
        setBusy(true);
        try {
            const r = await api("/merchant/invoices/generate", {
                method: "POST",
                body: { month },
            });
            setResult(r.data);
            await load();
        } catch (err) {
            setError(errorText(err));
        } finally {
            setBusy(false);
        }
    };

    return (
        <>
            <h1>Invoices</h1>
            {error && <div className="error">{error}</div>}

            <div className="card">
                <h2>Generate invoices for a month</h2>
                <form className="inline" onSubmit={generate}>
                    <label>
                        Billing month
                        <input
                            type="month"
                            value={month}
                            onChange={(e) => setMonth(e.target.value)}
                            required
                        />
                    </label>
                    <button type="submit" disabled={busy}>
                        {busy ? "Generating…" : "Generate"}
                    </button>
                </form>
                <p className="muted">
                    Only closed months can be invoiced. Every day in the period
                    must have completed usage aggregation.
                </p>

                {result && (
                    <div className="card info">
                        <strong>{result.month}:</strong> {result.created}{" "}
                        created, {result.already_existed} already existed,{" "}
                        {result.skipped.length} skipped.
                        {result.skipped.length > 0 && (
                            <ul>
                                {result.skipped.map((s) => (
                                    <li key={s.subscription_id}>
                                        Subscription {s.subscription_id}:{" "}
                                        {s.reason}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                )}
            </div>

            {openId && (
                <InvoicePanel
                    basePath="/merchant/invoices"
                    id={openId}
                    onClose={() => setOpenId(null)}
                />
            )}

            <div className="card">
                <table>
                    <thead>
                        <tr>
                            <th>Invoice</th>
                            <th>Customer</th>
                            <th>Period</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((inv) => (
                            <tr key={inv.id}>
                                <td>{inv.invoice_number}</td>
                                <td>{inv.customer?.name ?? "—"}</td>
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
                                        onClick={() => setOpenId(inv.id)}
                                    >
                                        View
                                    </button>
                                </td>
                            </tr>
                        ))}
                        {rows.length === 0 && (
                            <tr>
                                <td colSpan={6} className="muted">
                                    No invoices yet.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
        </>
    );
}
