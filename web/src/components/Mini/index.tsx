// Small hand-drawn charts for the cockpit (no chart library): a trend line, mini columns and a level ring.
import { theme } from 'antd';

type Pt = [string, number];

// Labels such as "07 Dec" or "Nov" mean a time series (Dashboards' day and month cards).
const TIME = /^(\d{2} [A-Z][a-z]{2}|Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)$/;

/** Trend line with a soft fill for a time series of 4+ points; mini columns for categories. */
export function Spark({ data, color, height = 44 }: { data: Pt[]; color: string; height?: number }) {
  const w = 160;
  if (!data.length) return <div style={{ height }} />;
  const max = Math.max(1, ...data.map((d) => d[1]));
  const label = data.map(([l, v]) => `${l} ${v}`).join(', ');
  if (data.length >= 4 && data.every(([l]) => TIME.test(l))) {
    const step = w / (data.length - 1);
    const pts = data.map(([, v], i) => [i * step, height - 3 - (v / max) * (height - 8)]);
    const line = pts.map(([x, y]) => `${x.toFixed(1)},${y.toFixed(1)}`).join(' ');
    return (
      <svg viewBox={`0 0 ${w} ${height}`} width="100%" height={height} role="img" aria-label={label} preserveAspectRatio="none">
        <polygon points={`0,${height} ${line} ${w},${height}`} fill={color} opacity={0.12} />
        <polyline points={line} fill="none" stroke={color} strokeWidth={2} vectorEffect="non-scaling-stroke" strokeLinejoin="round" />
      </svg>
    );
  }
  const bw = w / data.length;
  return (
    <svg viewBox={`0 0 ${w} ${height}`} width="100%" height={height} role="img" aria-label={label} preserveAspectRatio="none">
      {data.map(([l, v], i) => {
        const key = `bar-${i}`;
        const h = Math.max(2, (v / max) * (height - 4));
        return (
          <rect key={key} x={i * bw + 3} y={height - h} width={Math.max(3, bw - 6)} height={h} rx={2} fill={color} opacity={0.75}>
            <title>{`${l} — ${v}`}</title>
          </rect>
        );
      })}
    </svg>
  );
}

/** Ring split by level (high / medium / low) with the total in the middle. */
export function LevelRing({ parts, size = 120 }: { parts: { value: number; color: string; label: string }[]; size?: number }) {
  const { token } = theme.useToken();
  const total = parts.reduce((s, p) => s + p.value, 0);
  const r = size / 2 - 10;
  const c = 2 * Math.PI * r;
  let off = 0;
  return (
    <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`} role="img" aria-label={parts.map((p) => `${p.label} ${p.value}`).join(', ')}>
      <circle cx={size / 2} cy={size / 2} r={r} fill="none" stroke={token.colorFillSecondary} strokeWidth={12} />
      {total > 0 &&
        parts.map((p) => {
          const len = (p.value / total) * c;
          const el = (
            <circle
              key={p.label}
              cx={size / 2}
              cy={size / 2}
              r={r}
              fill="none"
              stroke={p.color}
              strokeWidth={12}
              strokeDasharray={`${len} ${c - len}`}
              strokeDashoffset={-off}
              transform={`rotate(-90 ${size / 2} ${size / 2})`}
            />
          );
          off += len;
          return el;
        })}
      <text x="50%" y="48%" textAnchor="middle" dominantBaseline="middle" fontSize={26} fontWeight={600} fill={token.colorText}>
        {total}
      </text>
      <text x="50%" y="66%" textAnchor="middle" fontSize={11} fill={token.colorTextSecondary}>
        alerts
      </text>
    </svg>
  );
}
