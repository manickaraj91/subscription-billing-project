import { Navigate, Route, Routes } from "react-router-dom";
import { useAuth } from "./auth/AuthContext.jsx";
import RequireRole from "./auth/RequireRole.jsx";
import Layout from "./components/Layout.jsx";
import LoginPage from "./pages/shared/LoginPage.jsx";
import CustomerLogin from "./pages/customer/Login.jsx";
import Register from "./pages/merchant/Register.jsx";
import MerchantDashboard from "./pages/merchant/Dashboard.jsx";
import Plans from "./pages/merchant/Plans.jsx";
import Customers from "./pages/merchant/Customers.jsx";
import CustomerDetail from "./pages/merchant/CustomerDetail.jsx";
import Subscriptions from "./pages/merchant/Subscriptions.jsx";
import Usage from "./pages/merchant/Usage.jsx";
import Invoices from "./pages/merchant/Invoices.jsx";
import CustomerHome from "./pages/customer/Home.jsx";
import UrlValidation from "./pages/customer/UrlValidation.jsx";

function Home() {
    const { user } = useAuth();
    if (!user) return <Navigate to="/merchant/login" replace />;
    return (
        <Navigate
            to={user.role === "customer" ? "/customer" : "/merchant"}
            replace
        />
    );
}

export default function App() {
    return (
        <Routes>
            <Route path="/" element={<Home />} />

            <Route
                path="/merchant/login"
                element={<LoginPage role="merchant_admin" />}
            />
            <Route path="/merchant/register" element={<Register />} />
            <Route path="/customer/login" element={<CustomerLogin />} />

            <Route
                element={
                    <RequireRole role="merchant_admin">
                        <Layout />
                    </RequireRole>
                }
            >
                <Route path="/merchant" element={<MerchantDashboard />} />
                <Route path="/merchant/plans" element={<Plans />} />
                <Route path="/merchant/customers" element={<Customers />} />
                <Route
                    path="/merchant/customers/:id"
                    element={<CustomerDetail />}
                />
                <Route
                    path="/merchant/subscriptions"
                    element={<Subscriptions />}
                />
                <Route path="/merchant/usage" element={<Usage />} />
                <Route path="/merchant/invoices" element={<Invoices />} />
            </Route>

            <Route
                element={
                    <RequireRole role="customer">
                        <Layout />
                    </RequireRole>
                }
            >
                <Route path="/customer" element={<CustomerHome />} />
                <Route
                    path="/customer/url-validation"
                    element={<UrlValidation />}
                />
            </Route>

            <Route path="*" element={<Navigate to="/" replace />} />
        </Routes>
    );
}
