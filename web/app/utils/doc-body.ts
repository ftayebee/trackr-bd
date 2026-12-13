/**
 * The docs' step bodies are plain strings in the locale files (vue-i18n allows no HTML and
 * no @ or | characters there). A tiny line format gives them structure, rendered as text
 * nodes, never as HTML:
 *   "## Heading", "- bullet", "1. numbered step", "> note", a blank line between paragraphs,
 *   and **bold** inside any line.
 */
export interface Span { text: string, bold: boolean }
export type DocBlock =
  | { type: 'h' | 'p' | 'note', text: Span[] }
  | { type: 'ul' | 'ol', items: Span[][] }

function spans(line: string): Span[] {
  return line.split(/(\*\*[^*]+\*\*)/).filter(Boolean)
    .map(part => part.startsWith('**') && part.endsWith('**') ? { text: part.slice(2, -2), bold: true } : { text: part, bold: false })
}

export function parseDocBody(body: string): DocBlock[] {
  const blocks: DocBlock[] = []
  for (const raw of body.split('\n')) {
    const line = raw.trim()
    const last = blocks[blocks.length - 1]
    if (!line) continue
    let m: RegExpMatchArray | null
    if ((m = line.match(/^##\s+(.*)$/))) blocks.push({ type: 'h', text: spans(m[1]!) })
    else if ((m = line.match(/^>\s*(.*)$/))) blocks.push({ type: 'note', text: spans(m[1]!) })
    else if ((m = line.match(/^-\s+(.*)$/))) {
      if (last?.type === 'ul') last.items.push(spans(m[1]!))
      else blocks.push({ type: 'ul', items: [spans(m[1]!)] })
    } else if ((m = line.match(/^\d+\.\s+(.*)$/))) {
      if (last?.type === 'ol') last.items.push(spans(m[1]!))
      else blocks.push({ type: 'ol', items: [spans(m[1]!)] })
    } else blocks.push({ type: 'p', text: spans(line) })
  }
  return blocks
}
