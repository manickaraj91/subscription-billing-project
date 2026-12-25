import { useEffect, useState } from "react";
import { Link, useParams } from "react-router-dom";
import { api, errorText } from "../../api/client.js";
import CustomerOverview from "../../components/CustomerOverview.jsx";

const currentMonth = () => new Date().toISOString().slice(0, 7);

export default function CustomerDetail() {
    const { id } = useParams();
    const [month, setMonth] = useState(currentMonth());
    const [data, setData] = useState(null);
    const [error, setError] = useState("");

    useEffect(() => {
        setError("");
        api(`/merchant/customers/${id}/overview?month=${month}`)
            .then((r) => setData(r.data))
            .catch((e) => setError(errorText(e)));
    }, [id, month]);

    return (
        <>
            <p>
                <Link to="/merchant/customers">← Back to customers</Link>
            </p>
            {error && <div className="error">{error}</div>}
            {!error && !data && <p>Loading…</p>}
            {data && (
                <CustomerOverview
                    data={data}
                    invoiceBasePath="/merchant/invoices"
                    month={month}
                    onMonthChange={setMonth}
                />
            )}
        </>
    );
}
