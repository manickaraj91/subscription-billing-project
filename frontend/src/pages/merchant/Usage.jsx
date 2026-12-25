import { useEffect, useState } from 'react';
import { api, errorText } from '../../api/client.js';

export default function Usage() {
  const [month, setMonth] = useState(new Date().toISOString().slice(0, 7));
  const [rows, setRows] = useState([]);
  const [error, setError] = useState('');

  useEffect(() => {
    api(`/merchant/usage?month=${month}`)
      .then((r) => setRows(r.data.rows))
      .catch((e) => setError(errorText(e)));
  }, [month]);

  return (
    <>
      <div className="toolbar">
        <h1>Usage</h1>
        <label style={{ marginLeft: 'auto' }}>
          Month
          <input type="month" value={month} onChange={(e) => setMonth(e.target.value)} />
        </label>
      </div>
      <p className="muted">Closed days only. Today appears after the day ends (UTC).</p>
      {error && <div className="error">{error}</div>}

      <div className="card">
        <table>
          <thead>
            <tr><th>Customer</th><th>Used</th><th>Allowance</th><th>% of allowance</th></tr>
          </thead>
          <tbody>
            {rows.map((r) => (
              <tr key={r.customer.id}>
                <td>{r.customer.name} <span className="muted">{r.customer.external_id}</span></td>
                <td>{r.used.toLocaleString()}</td>
                <td>{r.allowance !== null ? r.allowance.toLocaleString() : 'No plan'}</td>
                <td>
                  {r.percent !== null ? (
                    <div className="inline">
                      <div className={`bar ${r.percent > 100 ? 'over' : r.percent >= 80 ? 'warn' : ''}`}>
                        <span style={{ width: `${Math.min(r.percent, 100)}%` }} />
                      </div>
                      <span>{r.percent}%</span>
                    </div>
                  ) : '—'}
                </td>
              </tr>
            ))}
            {rows.length === 0 && (
              <tr><td colSpan={4} className="muted">No usage recorded for this month.</td></tr>
            )}
          </tbody>
        </table>
      </div>
    </>
  );
}