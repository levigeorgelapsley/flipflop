// Assertion helper for the e2e flows.
export function expect(cond, message) {
  if (!cond) throw new Error(message);
}

export function expectText(text, needle, where = 'page') {
  if (!text.includes(needle)) throw new Error(`${where} does not show "${needle}". It shows: ${text.replace(/\s+/g, ' ').slice(0, 300)}`);
}
