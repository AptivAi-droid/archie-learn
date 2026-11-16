// Deterministic marking in the browser, so a child gets feedback with no connection.
// Line-for-line mirror of backend/app/Libraries/Primary/Marker.php; both are tested against
// backend/content/primary/marker-vectors.json. The server re-marks everything on sync.
export function toInt(value) {
  if (typeof value === 'number') return Number.isInteger(value) ? value : null;
  if (typeof value !== 'string') return null;
  const clean = value.replace(/\s+/g, '');
  return /^-?\d{1,9}$/.test(clean) ? parseInt(clean, 10) : null;
}

export function normaliseWord(value) {
  return value.trim().toLowerCase().replace(/\s+/g, ' ').replace(/[.!?,]+$/, '');
}

export function normaliseOp(op) {
  const v = typeof op === 'string' ? op.trim() : '';
  if (v === '+') return '+';
  if (v === '-' || v === '−') return '-';
  if (v === 'x' || v === 'X' || v === '*' || v === '×') return 'x';
  return null;
}

export function mark(item, response) {
  const answer = item.answer;
  switch (item.kind) {
    case 'choice':
      return typeof response === 'string' && typeof answer === 'string' && response.trim() === answer;
    case 'number':
      return toInt(response) !== null && toInt(response) === toInt(answer);
    case 'word': {
      if (typeof response !== 'string') return false;
      const accepted = (Array.isArray(answer) ? answer : [answer]).map((a) => normaliseWord(String(a)));
      return accepted.includes(normaliseWord(response));
    }
    case 'build':
      return Array.isArray(answer) && Array.isArray(response) && response.length === answer.length
        && response.every((tile, i) => typeof tile === 'string' && tile === answer[i]);
    case 'equation': {
      if (!Array.isArray(answer) || response === null || typeof response !== 'object' || Array.isArray(response)) return false;
      const a = toInt(response.a);
      const b = toInt(response.b);
      const op = normaliseOp(response.op);
      if (a === null || b === null || op === null) return false;
      return answer.some((acc) => Array.isArray(acc) && acc.length === 3 && toInt(acc[0]) === a && normaliseOp(acc[1]) === op && toInt(acc[2]) === b);
    }
    default:
      return false;
  }
}

// Same rule as Config\Primary on the server (an untested design hypothesis): a finished lesson is
// offered again when fewer than 60% of at least 3 independent first tries were right.
export const MORE_PRACTICE_BELOW = 0.6;
export const MORE_PRACTICE_MIN = 3;

export function worthAnotherGo(firstTries) {
  const values = Object.values(firstTries);
  return values.length >= MORE_PRACTICE_MIN && values.filter(Boolean).length / values.length < MORE_PRACTICE_BELOW;
}
