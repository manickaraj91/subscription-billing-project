/** Simple SVG line chart. No dependency. */
export default function TrendChart({ data }) {
    if (!data?.length) return <p className="muted">No usage data.</p>;

    const W = 720;
    const H = 220;
    const P = 28;
    const max = Math.max(1, ...data.map((d) => d.quantity));

    const x = (i) => P + (i * (W - 2 * P)) / Math.max(1, data.length - 1);
    const y = (v) => H - P - (v / max) * (H - 2 * P);

    const path = data
        .map((d, i) => `${i === 0 ? "M" : "L"}${x(i)},${y(d.quantity)}`)
        .join(" ");

    return (
        <svg
            viewBox={`0 0 ${W} ${H}`}
            className="chart"
            role="img"
            aria-label="Daily usage"
        >
            <line x1={P} y1={H - P} x2={W - P} y2={H - P} stroke="#d1d5db" />
            <text x={P} y={P - 8} fontSize="11" fill="#6b7280">
                max {max}
            </text>
            <path d={path} fill="none" stroke="#4f46e5" strokeWidth="2" />
            {data.map((d, i) => (
                <circle
                    key={d.date}
                    cx={x(i)}
                    cy={y(d.quantity)}
                    r="2.5"
                    fill="#4f46e5"
                >
                    <title>{`${d.date}: ${d.quantity}`}</title>
                </circle>
            ))}
        </svg>
    );
}
