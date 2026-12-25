import { useState } from "react";
import { useNavigate, Link } from "react-router-dom";
import { useAuth } from "../../auth/AuthContext.jsx";
import { api, errorText } from "../../api/client.js";
import FieldError from "../../components/FieldError.jsx";

const EMPTY = {
    merchant_name: "",
    merchant_slug: "",
    name: "",
    email: "",
    password: "",
    password_confirmation: "",
};

export default function Register() {
    const { saveSession } = useAuth();
    const navigate = useNavigate();
    const [form, setForm] = useState(EMPTY);
    const [errors, setErrors] = useState({});
    const [error, setError] = useState("");
    const [apiKey, setApiKey] = useState(null);
    const [busy, setBusy] = useState(false);

    const set = (key) => (e) => setForm({ ...form, [key]: e.target.value });

    const submit = async (e) => {
        e.preventDefault();
        setError("");
        setErrors({});
        setBusy(true);
        try {
            const { data } = await api("/auth/merchant/register", {
                method: "POST",
                body: form,
                auth: false,
            });
            saveSession(data.token, data.user);
            setApiKey(data.api_key);
        } catch (err) {
            setError(errorText(err));
            setErrors(err.errors || {});
        } finally {
            setBusy(false);
        }
    };

    if (apiKey) {
        return (
            <div className="card auth-card">
                <h1>Account created</h1>
                <p>
                    Save this API key now. It is shown only once and cannot be
                    retrieved later.
                </p>
                <code className="key">{apiKey}</code>
                <button
                    onClick={() => navigate("/merchant", { replace: true })}
                >
                    Continue to dashboard
                </button>
            </div>
        );
    }

    return (
        <div className="card auth-card">
            <h1>Create merchant account</h1>
            {error && <div className="error">{error}</div>}

            <form className="stack" onSubmit={submit}>
                <label>
                    Business name
                    <input
                        required
                        value={form.merchant_name}
                        onChange={set("merchant_name")}
                    />
                    <FieldError errors={errors} name="merchant_name" />
                </label>
                <label>
                    Business slug (lowercase, numbers, hyphens)
                    <input
                        required
                        value={form.merchant_slug}
                        onChange={set("merchant_slug")}
                    />
                    <FieldError errors={errors} name="merchant_slug" />
                </label>
                <label>
                    Your name
                    <input required value={form.name} onChange={set("name")} />
                    <FieldError errors={errors} name="name" />
                </label>
                <label>
                    Email
                    <input
                        type="email"
                        required
                        value={form.email}
                        onChange={set("email")}
                    />
                    <FieldError errors={errors} name="email" />
                </label>
                <label>
                    Password (at least 12 characters)
                    <input
                        type="password"
                        required
                        minLength={12}
                        value={form.password}
                        onChange={set("password")}
                    />
                    <FieldError errors={errors} name="password" />
                </label>
                <label>
                    Confirm password
                    <input
                        type="password"
                        required
                        minLength={12}
                        value={form.password_confirmation}
                        onChange={set("password_confirmation")}
                    />
                </label>
                <button type="submit" disabled={busy}>
                    {busy ? "Creating…" : "Create account"}
                </button>
            </form>

            <p className="muted">
                Already registered? <Link to="/merchant/login">Sign in</Link>
            </p>
        </div>
    );
}
