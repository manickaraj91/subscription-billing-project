import { NavLink, Outlet, useNavigate } from "react-router-dom";
import { useAuth } from "../auth/AuthContext.jsx";

const MERCHANT_LINKS = [
    { to: "/merchant", label: "Dashboard", end: true },
    { to: "/merchant/customers", label: "Customers" },
    { to: "/merchant/subscriptions", label: "Subscriptions" },
    { to: "/merchant/plans", label: "Plans" },
    { to: "/merchant/usage", label: "Usage" },
    { to: "/merchant/invoices", label: "Invoices" },
];

const CUSTOMER_LINKS = [
    { to: "/customer", label: "My account", end: true },
    { to: "/customer/url-validation", label: "URL validation" },
];

export default function Layout() {
    const { user, logout } = useAuth();
    const navigate = useNavigate();
    const isMerchant = user.role === "merchant_admin";
    const links = isMerchant ? MERCHANT_LINKS : CUSTOMER_LINKS;

    const onLogout = async () => {
        await logout();
        navigate(isMerchant ? "/merchant/login" : "/customer/login", {
            replace: true,
        });
    };

    return (
        <div className="layout">
            <aside className="sidebar">
                <div className="brand">Subscription Billing</div>
                <nav>
                    {links.map((l) => (
                        <NavLink
                            key={l.to}
                            to={l.to}
                            end={l.end}
                            className={({ isActive }) =>
                                isActive ? "active" : ""
                            }
                        >
                            {l.label}
                        </NavLink>
                    ))}
                </nav>
                <div className="spacer" />
                <div className="account">
                    <div className="name">{user.name}</div>
                    <div>{isMerchant ? "Merchant admin" : "Customer"}</div>
                    <button className="secondary" onClick={onLogout}>
                        Sign out
                    </button>
                </div>
            </aside>
            <main className="content">
                <Outlet />
            </main>
        </div>
    );
}
