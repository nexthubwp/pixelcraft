import { useSyncExternalStore, type ComponentType } from 'react';

/** PixelCraft Pro adds its screens and panels to these slots. */
// eslint-disable-next-line @typescript-eslint/no-explicit-any -- every slot documents its own props.
type Slot = ComponentType<any>;

let slots: Record<string, Slot> = {};
const listeners = new Set<() => void>();

export function register(entries: Record<string, Slot>) {
  slots = { ...slots, ...entries };
  listeners.forEach((l) => l());
}

export function useSlot(name: string): Slot | undefined {
  return useSyncExternalStore(
    (cb) => {
      listeners.add(cb);
      return () => listeners.delete(cb);
    },
    () => slots[name],
  );
}
