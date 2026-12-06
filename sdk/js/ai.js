/** Stream your application's authenticated SSE endpoint. Provider keys never belong here. */
export async function* streamAi(url, { message, csrf, signal, fetchImpl = globalThis.fetch } = {}) {
  const target = new URL(url, globalThis.location?.href);
  if (globalThis.location && target.origin !== globalThis.location.origin)
    throw new Error('Use a same-origin AI endpoint.');
  const response = await fetchImpl(target, {
    method: 'POST',
    credentials: 'same-origin',
    signal,
    headers: {
      'Content-Type': 'application/json',
      'X-CSRF-Token': csrf,
      Accept: 'text/event-stream',
    },
    body: JSON.stringify({ message }),
  });
  if (!response.ok || !response.headers.get('content-type')?.startsWith('text/event-stream'))
    throw new Error('AI request unavailable.');
  const reader = response.body?.getReader();
  if (!reader) throw new Error('Streaming fetch is unavailable in this runtime.');
  const decoder = new TextDecoder('utf-8', { fatal: true });
  let buffer = '',
    total = 0,
    done = false;
  try {
    while (true) {
      const next = await reader.read();
      if (next.done) break;
      total += next.value.length;
      if (total > 8388608) throw new Error('AI response too large.');
      buffer += decoder.decode(next.value, { stream: true });
      let match;
      while ((match = /\r?\n\r?\n/.exec(buffer))) {
        const frame = buffer.slice(0, match.index);
        buffer = buffer.slice(match.index + match[0].length);
        if (frame.length > 65536) throw new Error('AI event too large.');
        let type = 'message',
          data = [];
        for (const line of frame.split(/\r?\n/)) {
          if (line.startsWith('event:')) type = line.slice(6).trim();
          if (line.startsWith('data:')) data.push(line.slice(5).replace(/^ /, ''));
        }
        if (!data.length) continue;
        const payload = JSON.parse(data.join('\n'));
        if (type === 'error') throw new Error('AI generation failed.');
        if (type === 'done') {
          done = true;
          return;
        }
        if (type === 'delta') {
          if (typeof payload.text !== 'string') throw new Error('Invalid AI delta.');
          yield payload.text;
        }
      }
      if (buffer.length > 65536) throw new Error('AI event too large.');
    }
    decoder.decode();
    if (!done) throw new Error('AI stream was interrupted.');
  } finally {
    try {
      await reader.cancel();
    } finally {
      reader.releaseLock();
    }
  }
}
