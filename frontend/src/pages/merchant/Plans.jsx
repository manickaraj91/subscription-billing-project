import { useEffect, useState } from 'react';
import { api, errorText } from '../../api/client.js';
import FieldError from '../../components/FieldError.jsx';

const EMPTY = {
  code: '',
  name: '',
  currency: 'USD',
  base_price: '',
  included_units: 0,
  overage_unit_price: '',
  is_active: true,
};

export default function Plans() {
  const [plans, setPlans] = useState([]);
  const [form, setForm] = useState(EMPTY);
  const [editingId, setEditingId] = useState(null);
  const [errors, setErrors] = useState({});
  const [error, setError] = useState('');

  const load = () => api('/merchant/plans').then((r) => setPlans(r.data)).catch((e) => setError(errorText(e)));

  useEffect(() => { load(); }, []);

  const set = (key) => (e) => {
    const value = e.target.type === 'checkbox' ? e.target.checked : e.target.value;
    setForm({ ...form, [key]: value });
  };

  const startEdit = (p) => {
    setEditingId(p.id);
    setErrors({});
    setError('');
    setForm({
      code: p.code,
      name: p.name,
      currency: p.currency,
      base_price: p.base_price,
      included_units: p.included_units,
      overage_unit_price: p.overage_unit_price ?? '',
      is_active: p.is_active,
    });
  };

  const reset = () => {
    setEditingId(null);
    setForm(EMPTY);
    setErrors({});
  };

  const submit = async (e) => {
    e.preventDefault();
    setError('');
    setErrors({});

    const body = {
      ...form,
      included_units: Number(form.included_units),
      overage_unit_price: form.overage_unit_price === '' ? null : form.overage_unit_price,
    };

    try {
      if (editingId) {
        await api(`/merchant/plans/${editingId}`, { method: 'PUT', body });
      } else {
        await api('/merchant/plans', { method: 'POST', body });
      }
      reset();
      await load();
    } catch (err) {
      setError(errorText(err));
      setErrors(err.errors || {});
    }
  };

  const remove = async (p) => {
    if (!confirm(`Delete plan "${p.name}"? Plans used by subscriptions cannot be deleted.`)) return;
    setError('');
    try {
      await api(`/merchant/plans/${p.id}`, { method: 'DELETE' });
      await load();
    } catch (err) {
      setError(errorText(err));
    }
  };

  return (
    <>
      <h1>Plans</h1>
      {error && <div className="error">{error}</div>}

      <div className="card">
        <h2>{editingId ? 'Edit plan' : 'New plan'}</h2>
        <form className="stack" onSubmit={submit}>
          <div className="toolbar">
            <label>Code<input required value={form.code} onChange={set('code')} /><FieldError errors={errors} name="code" /></label>
            <label>Name<input required value={form.name} onChange={set('name')} /><FieldError errors={errors} name="name" /></label>
            <label>Currency<input required maxLength={3} value={form.currency} onChange={set('currency')} /></label>
            <label>Base price<input required value={form.base_price} onChange={set('base_price')} placeholder="29.00" /><FieldError errors={errors} name="base_price" /></label>
            <label>Included units<input required type="number" min="0" value={form.included_units} onChange={set('included_units')} /></label>
            <label>Overage per unit<input value={form.overage_unit_price} onChange={set('overage_unit_price')} placeholder="0.0500" /><FieldError errors={errors} name="overage_unit_price" /></label>
            <label><span><input type="checkbox" checked={form.is_active} onChange={set('is_active')} /> Active</span></label>
          </div>
          <div className="inline">
            <button type="submit">{editingId ? 'Save changes' : 'Create plan'}</button>
            {editingId && <button type="button" className="secondary" onClick={reset}>Cancel</button>}
          </div>
        </form>
      </div>

      <div className="card">
        <table>
          <thead>
            <tr><th>Code</th><th>Name</th><th>Base price</th><th>Included</th><th>Overage</th><th>Status</th><th></th></tr>
          </thead>
          <tbody>
            {plans.map((p) => (
              <tr key={p.id}>
                <td>{p.code}</td>
                <td>{p.name}</td>
                <td>{p.currency} {p.base_price}</td>
                <td>{p.included_units.toLocaleString()}</td>
                <td>{p.overage_unit_price ?? '—'}</td>
                <td>{p.is_active ? 'Active' : 'Inactive'}</td>
                <td className="inline">
                  <button className="secondary" onClick={() => startEdit(p)}>Edit</button>{' '}
                  <button className="danger" onClick={() => remove(p)}>Delete</button>
                </td>
              </tr>
            ))}
            {plans.length === 0 && <tr><td colSpan={7} className="muted">No plans yet.</td></tr>}
          </tbody>
        </table>
      </div>
    </>
  );
}