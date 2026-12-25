import { useEffect, useState } from "react";
import { api, errorText } from "../api/client.js";

/** Shows one invoice with its line items. basePath is '/merchant/invoices' or '/customer/invoices'. */
export default function InvoicePanel({ basePath, id, onClose }) {
    const [inv, setInv] = useState(null);
    const [error, setError] = useState("");

    useEffect(() => {
        setInv(null);
        setError("");
        api(`${basePath}/${id}`)
            .then((r) => setInv(r.data))
            .catch((e) => setError(errorText(e)));
    }, [basePath, id]);

    if (error) return <div className="card error">{error}</div>;
    if (!inv) return <div className="card">Loading invoice…</div>;

    return (
        <div className="card">
            <div className="toolbar">
                <h2 style={{ margin: 0 }}>Invoice {inv.invoice_number}</h2>
                <span className="pill">{inv.status}</span>
                <button
                    className="secondary"
                    style={{ marginLeft: "auto" }}
                    onClick={onClose}
                >
                    Close
                </button>
            </div>
            <p className="muted">
                {inv.customer
                    ? `${inv.customer.name} (${inv.customer.external_id}) · `
                    : ""}
                {inv.period_start} to {inv.period_end}
            </p>

            <table>
                <thead>
                    <tr>
                        <th>Type</th>
                        <th>Description</th>
                        <th>Units</th>
                        <th>Unit price</th>
                        <th>Amount</th>
                    </tr>
                </thead>
                <tbody>
                    {inv.lines.map((l) => (
                        <tr key={l.id}>
                            <td>
                                {l.line_type === "base_fee"
                                    ? "Base fee"
                                    : "Overage"}
                            </td>
                            <td>{l.description}</td>
                            <td>
                                {l.units !== null
                                    ? l.units.toLocaleString()
                                    : "—"}
                            </td>
                            <td>{l.unit_price ?? "—"}</td>
                            <td>{l.amount}</td>
                        </tr>
                    ))}
                </tbody>
                <tfoot>
                    <tr>
                        <th colSpan={4} style={{ textAlign: "right" }}>
                            Total
                        </th>
                        <th>
                            {inv.currency} {inv.total}
                        </th>
                    </tr>
                </tfoot>
            </table>
        </div>
    );
}
