import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { api, errorText } from "../../api/client.js";
import FieldError from "../../components/FieldError.jsx";

const EMPTY = { external_id: "", name: "", email: "" };

export default function Customers() {
    const [customers, setCustomers] = useState([]);
    const [plans, setPlans] = useState([]);
    const [form, setForm] = useState(EMPTY);
    const [errors, setErrors] = useState({});
    const [error, setError] = useState("");

    const load = async () => {
        const [c, p] = await Promise.all([
            api("/merchant/customers"),
            api("/merchant/plans"),
        ]);
        setCustomers(c.data);
        setPlans(p.data.filter((plan) => plan.is_active));
    };

    useEffect(() => {
        load().catch((e) => setError(errorText(e)));
    }, []);

    // Runs an action, then refreshes the list. Shows any error.
    const run = async (action) => {
        setError("");
        try {
            await action();
            await load();
            return true;
        } catch (err) {
            setError(errorText(err));
            return false;
        }
    };

    const createCustomer = async (e) => {
        e.preventDefault();
        setErrors({});
        try {
            await api("/merchant/customers", { method: "POST", body: form });
            setForm(EMPTY);
            await load();
        } catch (err) {
            setError(errorText(err));
            setErrors(err.errors || {});
        }
    };

    return (
        <>
            <h1>Customers</h1>
            {error && <div className="error">{error}</div>}

            <div className="card">
                <h2>New customer</h2>
                <form className="inline" onSubmit={createCustomer}>
                    <label>
                        External ID
                        <input
                            required
                            value={form.external_id}
                            onChange={(e) =>
                                setForm({
                                    ...form,
                                    external_id: e.target.value,
                                })
                            }
                        />
                        <FieldError errors={errors} name="external_id" />
                    </label>
                    <label>
                        Name
                        <input
                            required
                            value={form.name}
                            onChange={(e) =>
                                setForm({ ...form, name: e.target.value })
                            }
                        />
                        <FieldError errors={errors} name="name" />
                    </label>
                    <label>
                        Email
                        <input
                            type="email"
                            required
                            value={form.email}
                            onChange={(e) =>
                                setForm({ ...form, email: e.target.value })
                            }
                        />
                        <FieldError errors={errors} name="email" />
                    </label>
                    <button type="submit">Add customer</button>
                </form>
            </div>

            <div className="card">
                <table>
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>External ID</th>
                            <th>Email</th>
                            <th>Subscription</th>
                            <th>Portal login</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        {customers.map((c) => (
                            <CustomerRow
                                key={c.id}
                                customer={c}
                                plans={plans}
                                run={run}
                            />
                        ))}
                        {customers.length === 0 && (
                            <tr>
                                <td colSpan={6} className="muted">
                                    No customers yet.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
        </>
    );
}

function CustomerRow({ customer: c, plans, run }) {
    const [planId, setPlanId] = useState("");
    const [password, setPassword] = useState("");
    const hasSubscription = Boolean(c.active_subscription_id);

    const subscribe = () =>
        run(() =>
            api(`/merchant/customers/${c.id}/subscription`, {
                method: "POST",
                body: { plan_id: Number(planId) },
            }),
        );

    const changePlan = () =>
        run(() =>
            api(
                `/merchant/subscriptions/${c.active_subscription_id}/change-plan`,
                {
                    method: "POST",
                    body: { plan_id: Number(planId) },
                },
            ),
        );

    const createPortal = async () => {
        const ok = await run(() =>
            api(`/merchant/customers/${c.id}/portal-account`, {
                method: "POST",
                body: { password },
            }),
        );
        if (ok) setPassword("");
    };

    const remove = () => {
        if (!confirm(`Delete ${c.name}?`)) return;
        run(() => api(`/merchant/customers/${c.id}`, { method: "DELETE" }));
    };

    return (
        <tr>
            <td>
                <Link to={`/merchant/customers/${c.id}`}>{c.name}</Link>
            </td>
            <td>{c.external_id}</td>
            <td>{c.email}</td>
            <td>
                {hasSubscription ? (
                    <form
                        className="inline"
                        onSubmit={(e) => {
                            e.preventDefault();
                            changePlan();
                        }}
                    >
                        <select
                            value={planId}
                            onChange={(e) => setPlanId(e.target.value)}
                            required
                        >
                            <option value="">Change to…</option>
                            {plans.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.name}
                                </option>
                            ))}
                        </select>
                        <button
                            type="submit"
                            className="secondary"
                            disabled={!planId}
                        >
                            Change
                        </button>
                    </form>
                ) : (
                    <form
                        className="inline"
                        onSubmit={(e) => {
                            e.preventDefault();
                            subscribe();
                        }}
                    >
                        <select
                            value={planId}
                            onChange={(e) => setPlanId(e.target.value)}
                            required
                        >
                            <option value="">Choose plan…</option>
                            {plans.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.name}
                                </option>
                            ))}
                        </select>
                        <button type="submit" disabled={!planId}>
                            Subscribe
                        </button>
                    </form>
                )}
            </td>
            <td>
                <form
                    className="inline"
                    onSubmit={(e) => {
                        e.preventDefault();
                        createPortal();
                    }}
                >
                    <input
                        type="password"
                        placeholder="Set password (12+)"
                        minLength={12}
                        value={password}
                        onChange={(e) => setPassword(e.target.value)}
                        required
                    />
                    <button
                        type="submit"
                        className="secondary"
                        disabled={password.length < 12}
                    >
                        Create
                    </button>
                </form>
            </td>
            <td>
                <button className="danger" onClick={remove}>
                    Delete
                </button>
            </td>
        </tr>
    );
}
