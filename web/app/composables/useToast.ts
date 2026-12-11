export interface Toast { id: number, kind: 'ok' | 'bad' | 'info', text: string }

let seq = 0

export function useToast() {
  const toasts = useState<Toast[]>('toasts', () => [])
  function push(text: string, kind: Toast['kind'] = 'info', ms = 4200) {
    const id = ++seq
    toasts.value.push({ id, kind, text })
    setTimeout(() => { toasts.value = toasts.value.filter(t => t.id !== id) }, ms)
  }
  return {
    toasts,
    ok: (t: string) => push(t, 'ok'),
    bad: (t: string) => push(t, 'bad', 6500),
    info: (t: string) => push(t, 'info'),
  }
}
