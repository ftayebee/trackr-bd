// localStorage and sessionStorage can throw (private browsing, blocked storage). Nothing here ever does.
type Kind = "localStorage" | "sessionStorage";

export function read(win: Window, kind: Kind, key: string): string | null {
  try {
    return win[kind].getItem(key);
  } catch {
    return null;
  }
}

export function write(win: Window, kind: Kind, key: string, value: string): void {
  try {
    win[kind].setItem(key, value);
  } catch {
    // Not stored: the next page starts from scratch.
  }
}

export function remove(win: Window, kind: Kind, key: string): void {
  try {
    win[kind].removeItem(key);
  } catch {
    // Nothing to remove.
  }
}
