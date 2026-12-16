import { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';
import { errorText } from '@/lib/utils';

/** Edit a copy of some settings; nothing changes on the site until Save. */
export function useDraft<T extends object>(source: T, save: (changes: Partial<T>) => Promise<unknown>) {
  const [edits, setEdits] = useState<Partial<T>>({});
  const [saving, setSaving] = useState(false);
  const draft = useMemo(() => ({ ...source, ...edits }), [source, edits]);
  const changes = useMemo(
    () => Object.fromEntries(Object.entries(edits).filter(([k, v]) => JSON.stringify(v) !== JSON.stringify(source[k as keyof T]))) as Partial<T>,
    [edits, source],
  );
  const dirty = Object.keys(changes).length > 0;
  useEffect(() => {
    if (!dirty) return;
    const warn = (e: BeforeUnloadEvent) => e.preventDefault();
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [dirty]);
  return {
    draft,
    dirty,
    saving,
    set: (next: Partial<T>) => setEdits((e) => ({ ...e, ...next })),
    reset: () => setEdits({}),
    save: async () => {
      setSaving(true);
      try {
        await save(changes);
        setEdits({});
        toast.success('Settings saved');
        return true;
      } catch (e) {
        toast.error(errorText(e));
        return false;
      } finally {
        setSaving(false);
      }
    },
  };
}
export type Draft<T extends object> = ReturnType<typeof useDraft<T>>;
