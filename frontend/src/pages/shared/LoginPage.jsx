import { useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { useAuth } from "../../auth/AuthContext.jsx";
import { errorText } from "../../api/client.js";

export default function LoginPage({ role }) {
    const { login } = useAuth();
    const navigate = useNavigate();
    const isMerchant = role === "merchant_admin";

    const [email, setEmail] = useState("");
    const [password, setPassword] = useState("");
    const [error, setError] = useState("");
    const [busy, setBusy] = useState(false);

    const submit = async (e) => {
        e.preventDefault();
        setError("");
        setBusy(true);
        try {
            await login(
                isMerchant ? "/auth/merchant/login" : "/auth/customer/login",
                email,
                password,
            );
            navigate(isMerchant ? "/merchant" : "/customer", { replace: true });
        } catch (err) {
            setError(errorText(err));
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="card auth-card">
            <h1>{isMerchant ? "Merchant sign in" : "Customer sign in"}</h1>
            <p className="muted">
                {isMerchant
                    ? "Manage plans, customers and billing."
                    : "View your plan, usage and invoices."}
            </p>

            {error && <div className="error">{error}</div>}

            <form className="stack" onSubmit={submit}>
                <label>
                    Email
                    <input
                        type="email"
                        required
                        value={email}
                        onChange={(e) => setEmail(e.target.value)}
                    />
                </label>
                <label>
                    Password
                    <input
                        type="password"
                        required
                        value={password}
                        onChange={(e) => setPassword(e.target.value)}
                    />
                </label>
                <button type="submit" disabled={busy}>
                    {busy ? "Signing in…" : "Sign in"}
                </button>
            </form>

            {isMerchant && (
                <p className="muted">
                    No account?{" "}
                    <Link to="/merchant/register">
                        Create a merchant account
                    </Link>
                </p>
            )}
        </div>
    );
}
