import React, { useEffect, useState } from 'react';
import {
  View,
  Text,
  TextInput,
  Button,
  ScrollView,
  StyleSheet,
  useColorScheme,
} from 'react-native';

/** Supply an identity-partitioned OfflineSync and current-auth transport from your app. */
export default function OfflineNotes({ queue, transport }) {
  const [snapshot, setSnapshot] = useState(null),
    [title, setTitle] = useState(''),
    [busy, setBusy] = useState(false),
    [status, setStatus] = useState('Ready.');
  const dark = useColorScheme() === 'dark',
    palette = {
      background: dark ? '#101d27' : '#f4f8fc',
      panel: dark ? '#1b2b36' : '#ffffff',
      ink: dark ? '#f4f8fc' : '#172e3c',
      line: dark ? '#697e8b' : '#b7c7d1',
    };
  async function refresh() {
    const next = await queue.snapshot();
    setSnapshot(next);
    return next;
  }
  useEffect(() => {
    let active = true;
    setSnapshot(null);
    queue
      .snapshot()
      .then((value) => {
        if (active) setSnapshot(value);
      })
      .catch(() => {
        if (active) setStatus('This device’s saved data is unavailable.');
      });
    return () => {
      active = false;
    };
  }, [queue]);
  async function action(work) {
    if (busy) return;
    setBusy(true);
    try {
      await work();
      await refresh();
    } catch {
      setStatus('The change could not be completed. Your saved edits remain on this device.');
    } finally {
      setBusy(false);
    }
  }
  const pending = snapshot?.pending.find((item) => item.id === 'welcome-note'),
    record = snapshot?.records['welcome-note'];
  async function save() {
    await action(async () => {
      await queue.enqueue('welcome-note', record?.revision ?? 0, { title });
      setStatus('Saved on this device. Sync when you are ready.');
    });
  }
  async function sync() {
    await action(async () => {
      const pulled = await queue.pull(transport);
      if (pulled.status === 'reset_required') {
        setStatus(
          'The server needs a fresh download. Keep your offline edits and choose Reload server data.',
        );
        return;
      }
      const result = await queue.flush(transport);
      if (result.status === 'conflict') {
        await queue.pull(transport);
        setStatus('This note changed or was deleted on another device. Choose how to resolve it.');
      } else if (result.status === 'auth_required')
        setStatus('Sign in again to sync. Your offline edits are still saved.');
      else if (result.status === 'offline')
        setStatus('You are offline. Your edits are still saved.');
      else setStatus('Synchronization complete.');
    });
  }
  return (
    <ScrollView contentContainerStyle={[styles.page, { backgroundColor: palette.background }]}>
      <Text style={[styles.heading, { color: palette.ink }]} accessibilityRole="header">
        My offline note
      </Text>
      <View style={[styles.card, { backgroundColor: palette.panel, borderColor: palette.line }]}>
        <Text style={{ color: palette.ink }}>Note title</Text>
        <TextInput
          accessibilityLabel="Note title"
          value={title}
          onChangeText={setTitle}
          maxLength={120}
          editable={!busy && !pending}
          style={[styles.input, { color: palette.ink, borderColor: palette.line }]}
        />
        <Button
          title="Save offline"
          onPress={save}
          disabled={busy || Boolean(pending) || !title.trim()}
        />
        <Button title="Sync now" onPress={sync} disabled={busy} />
        <Text style={[styles.status, { color: palette.ink }]} accessibilityLiveRegion="polite">
          {status}
        </Text>
        <Text style={{ color: palette.ink }}>
          {snapshot?.pending.length ?? 0} edits waiting to sync
        </Text>
      </View>
      {pending?.state === 'conflict' && (
        <View style={[styles.card, { backgroundColor: palette.panel, borderColor: palette.line }]}>
          <Text style={{ color: palette.ink }} accessibilityRole="header">
            Resolve this edit
          </Text>
          <Text style={{ color: palette.ink }}>
            Review your draft and the server version before choosing.
          </Text>
          <Text style={{ color: palette.ink }}>
            Your draft: {String(pending.data?.title ?? '')}
          </Text>
          <Text style={{ color: palette.ink }}>
            Server: {record?.deleted ? 'Deleted' : String(record?.data?.title ?? 'No server note')}
          </Text>
          <Button
            title="Use server version"
            disabled={busy}
            onPress={() =>
              action(async () => {
                await queue.resolveConflict(pending.operation_id, { action: 'drop' });
                setTitle(record?.data?.title ?? '');
                setStatus('Using the server version.');
              })
            }
          />
          <Button
            title="Keep my edit"
            disabled={busy}
            onPress={() =>
              action(async () => {
                await queue.resolveConflict(pending.operation_id, {
                  action: 'rebase',
                  expectedRevision: record?.revision ?? 0,
                  value: pending.data,
                });
                setStatus('Your reviewed edit is queued. Choose Sync now to send it.');
              })
            }
          />
        </View>
      )}
      <Button
        title="Reload server data"
        disabled={busy}
        onPress={() =>
          action(async () => {
            await queue.resetFeed();
            await queue.pull(transport);
            setStatus('Server data reloaded. Offline edits were kept.');
          })
        }
      />
    </ScrollView>
  );
}
const styles = StyleSheet.create({
  page: { padding: 24, gap: 20, minHeight: '100%' },
  heading: { fontSize: 28, fontWeight: '700' },
  card: { borderWidth: 1, borderRadius: 16, padding: 20, gap: 16 },
  input: { borderWidth: 1, borderRadius: 8, minHeight: 48, padding: 12 },
  status: { lineHeight: 24 },
});
