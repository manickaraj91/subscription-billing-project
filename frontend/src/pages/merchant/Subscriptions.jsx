import { useEffect, useState } from 'react';
import { api, errorText } from '../../api/client.js';

export default function Subscriptions() {
  const [rows, setRows] = useState([]);
  const [error, setError] = useState('');

  useEffect(() => {
    api('/merchant/subscriptions')
      .then((r) => setRows(r.data))
      .catch((e) => setError(errorText(e)));
  }, []);

  return (
    <>
      <h1>Subscriptions</h1>
      {error && <div className="error">{error}</div>}

      <div className="card">
        <table>
          <thead>
            <tr>
              <th>Customer</th>
              <th>Plan</th>
              <th>Base price</th>
              <th>Included units</th>
              <th>Status</th>
              <th>Started</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((s) => (
              <tr key={s.id}>
                <td>{s.customer?.name ?? '—'} <span className="muted">{s.customer?.external_id}</span></td>
                <td><span className="pill">{s.plan_code ?? '—'}</span></td>
                <td>{s.base_price ?? '—'}</td>
                <td>{s.included_units?.toLocaleString() ?? '—'}</td>
                <td>{s.status}</td>
                <td>{s.started_at ? new Date(s.started_at).toLocaleDateString() : '—'}</td>
              </tr>
            ))}
            {rows.length === 0 && (
              <tr><td colSpan={6} className="muted">No subscriptions yet.</td></tr>
            )}
          </tbody>
        </table>
      </div>
    </>
  );
}