import { useEffect, useState } from "react";
import { api, errorText } from "../../api/client.js";

const STATUS_LABEL = {
    success: "Success",
    failed: "Failed",
    rejected: "Rejected",
    pending: "Pending",
};

export default function UrlValidation() {
    const [balance, setBalance] = useState(null);
    const [history, setHistory] = useState([]);
    const [url, setUrl] = useState("");
    const [outcome, setOutcome] = useState(null);
    const [error, setError] = useState("");
    const [busy, setBusy] = useState(false);

    const load = () =>
        Promise.all([
            api("/customer/units"),
            api("/customer/unit-transactions"),
        ])
            .then(([b, h]) => {
                setBalance(b.data);
                setHistory(h.data);
            })
            .catch((e) => setError(errorText(e)));

    useEffect(() => {
        load();
    }, []);

    const submit = async (e) => {
        e.preventDefault();
        setError("");
        setOutcome(null);
        setBusy(true);
        try {
            const r = await api("/customer/url-validations", {
                method: "POST",
                body: { url },
            });
            setOutcome(r);
        } catch (err) {
            // 402 and 502 responses carry the same outcome body as success.
            if (err.body?.status) setOutcome(err.body);
            else setError(errorText(err));
        } finally {
            setBusy(false);
            load();
        }
    };

    if (!balance) return <p className="muted">{error || "Loading…"}</p>;

    const canCheck =
        balance.has_subscription && balance.remaining >= balance.unit_cost;
    const usedPct =
        balance.included > 0
            ? Math.round((balance.consumed / balance.included) * 100)
            : 0;

    return (
        <>
            <div className="page-head">
                <div>
                    <h1>URL validation</h1>
                    <p className="muted">
                        Each check uses {balance.unit_cost} units. Units are
                        only deducted when the validator succeeds.
                    </p>
                </div>
                {balance.plan_code && (
                    <span className="pill">Plan: {balance.plan_code}</span>
                )}
            </div>

            {!balance.has_subscription && (
                <div className="error">
                    You don't have an active subscription. Contact your provider
                    to subscribe.
                </div>
            )}
            {balance.has_subscription && !canCheck && (
                <div className="error">
                    Insufficient units. Please upgrade or renew your
                    subscription.
                </div>
            )}
            {error && <div className="error">{error}</div>}

            <div className="grid3">
                <div className="card stat accent-blue">
                    <div className="label">Units remaining</div>
                    <div className="value">
                        {balance.remaining.toLocaleString()}
                    </div>
                    <div
                        className="bar"
                        style={{ width: "100%", marginBottom: 6 }}
                    >
                        <span style={{ width: `${Math.min(usedPct, 100)}%` }} />
                    </div>
                    <div className="hint">
                        {balance.consumed.toLocaleString()} of{" "}
                        {balance.included.toLocaleString()} used this cycle
                    </div>
                </div>

                <div className="card stat accent-green">
                    <div className="label">Checks left</div>
                    <div className="value">{balance.calls_remaining}</div>
                    <div className="hint">
                        {balance.unit_cost} units per check
                    </div>
                </div>

                <div className="card stat accent-amber">
                    <div className="label">Renews on</div>
                    <div className="value">{balance.renews_on ?? "—"}</div>
                    <div className="hint">
                        Cycle started {balance.cycle_start ?? "—"}
                    </div>
                </div>
            </div>

            <div className="card">
                <h2>Validate a URL</h2>
                <form className="inline" onSubmit={submit}>
                    <input
                        type="url"
                        required
                        placeholder="https://example.com"
                        value={url}
                        onChange={(e) => setUrl(e.target.value)}
                        style={{ minWidth: 340, flex: 1 }}
                    />
                    <button type="submit" disabled={busy || !canCheck}>
                        {busy
                            ? "Validating…"
                            : `Validate (${balance.unit_cost} units)`}
                    </button>
                </form>
            </div>

            {outcome && (
                <div
                    className={`card ${outcome.status === "success" ? "success" : "alert"}`}
                >
                    <div
                        className="toolbar"
                        style={{
                            display: "flex",
                            gap: 10,
                            alignItems: "center",
                            marginBottom: 8,
                        }}
                    >
                        <h2 style={{ margin: 0 }}>
                            {outcome.status === "success"
                                ? "Validated"
                                : "Not validated"}
                        </h2>
                        <span className={`badge ${outcome.status}`}>
                            {STATUS_LABEL[outcome.status] ?? outcome.status}
                        </span>
                    </div>
                    <p>{outcome.message}</p>
                    <p className="muted">
                        API executed: {outcome.api_executed ? "yes" : "no"} ·
                        Units deducted: {outcome.units_deducted} · Remaining
                        units: {outcome.remaining_units}
                    </p>
                    {outcome.result && (
                        <pre
                            style={{
                                whiteSpace: "pre-wrap",
                                background: "#f8fafc",
                                padding: 12,
                                borderRadius: 8,
                                fontSize: 13,
                            }}
                        >
                            {JSON.stringify(outcome.result, null, 2)}
                        </pre>
                    )}
                </div>
            )}

            <div className="card">
                <h2>Unit history</h2>
                <div className="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>When</th>
                                <th>URL</th>
                                <th>Status</th>
                                <th>Units</th>
                                <th>Remaining</th>
                                <th>Plan</th>
                                <th>Note</th>
                            </tr>
                        </thead>
                        <tbody>
                            {history.map((t) => (
                                <tr key={t.id}>
                                    <td style={{ whiteSpace: "nowrap" }}>
                                        {t.created_at
                                            ? new Date(
                                                  t.created_at,
                                              ).toLocaleString()
                                            : "—"}
                                    </td>
                                    <td
                                        style={{
                                            maxWidth: 320,
                                            overflow: "hidden",
                                            textOverflow: "ellipsis",
                                            whiteSpace: "nowrap",
                                        }}
                                    >
                                        {t.url ? (
                                            <a
                                                href={t.url}
                                                target="_blank"
                                                rel="noreferrer"
                                                title={t.url}
                                            >
                                                {t.url}
                                            </a>
                                        ) : (
                                            "—"
                                        )}
                                    </td>
                                    <td>
                                        <span className={`badge ${t.status}`}>
                                            {STATUS_LABEL[t.status] ?? t.status}
                                        </span>
                                    </td>
                                    <td>{t.units}</td>
                                    <td>{t.remaining_units ?? "—"}</td>
                                    <td>{t.plan_code ?? "—"}</td>
                                    <td className="muted">{t.error ?? ""}</td>
                                </tr>
                            ))}
                            {history.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={7}
                                        className="muted"
                                        style={{
                                            textAlign: "center",
                                            padding: "2rem",
                                        }}
                                    >
                                        No checks yet. Validate a URL above to
                                        get started.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}
