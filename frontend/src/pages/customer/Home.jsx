import { useEffect, useState } from "react";
import { api, errorText } from "../../api/client.js";
import CustomerOverview from "../../components/CustomerOverview.jsx";

const currentMonth = () => new Date().toISOString().slice(0, 7);

export default function CustomerHome() {
    const [month, setMonth] = useState(currentMonth());
    const [data, setData] = useState(null);
    const [error, setError] = useState("");

    useEffect(() => {
        setError("");
        api(`/customer/dashboard?month=${month}`)
            .then((r) => setData(r.data))
            .catch((e) => setError(errorText(e)));
    }, [month]);

    if (error) return <p className="error">{error}</p>;
    if (!data) return <p>Loading…</p>;

    return (
        <CustomerOverview
            data={data}
            invoiceBasePath="/customer/invoices"
            month={month}
            onMonthChange={setMonth}
            title={`Welcome, ${data.customer.name}`}
        />
    );
}
