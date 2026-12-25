import { Navigate } from "react-router-dom";
import { useAuth } from "./AuthContext.jsx";

const LOGIN_FOR = {
    merchant_admin: "/merchant/login",
    customer: "/customer/login",
};

/** Guards a route by role. Wrong-role users are sent to their own area. */
export default function RequireRole({ role, children }) {
    const { user } = useAuth();

    if (!user) return <Navigate to={LOGIN_FOR[role]} replace />;
    if (user.role !== role)
        return (
            <Navigate
                to={user.role === "customer" ? "/customer" : "/merchant"}
                replace
            />
        );

    return children;
}
