const UNSAFE = ["__proto__", "constructor", "prototype"];

/**
 * A posted settings form as the object the sanitizers in shared/settings read:
 * `leadForms` is the list of every ticked value, `eventNames[purchase]` becomes `{ eventNames: { purchase } }`,
 * and any other key keeps its last text value. Files are left out.
 */
export function formToObject(fd: FormData): Record<string, unknown> {
  const out: Record<string, unknown> = {};
  const eventNames: Record<string, string> = {};
  let hasEventNames = false;

  for (const [key, value] of fd.entries()) {
    if (typeof value !== "string" || UNSAFE.includes(key)) continue;

    const named = /^eventNames\[([A-Za-z0-9_]+)\]$/.exec(key);
    if (named) {
      if (UNSAFE.includes(named[1])) continue;
      eventNames[named[1]] = value;
      hasEventNames = true;
    } else if (key === "leadForms") {
      const list = Array.isArray(out.leadForms) ? (out.leadForms as string[]) : [];
      list.push(value);
      out.leadForms = list;
    } else {
      out[key] = value;
    }
  }

  if (hasEventNames) out.eventNames = eventNames;
  return out;
}
