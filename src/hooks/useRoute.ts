import { useSyncExternalStore } from 'react';

const read = () => window.location.hash.replace(/^#\/?/, '') || 'overview';
const subscribe = (cb: () => void) => {
  window.addEventListener('hashchange', cb);
  return () => window.removeEventListener('hashchange', cb);
};

export function navigate(to: string) {
  window.location.hash = `#/${to}`;
}

/** Address like #/media?status=failed */
export function useRoute() {
  const raw = useSyncExternalStore(subscribe, read);
  const [page, query = ''] = raw.split('?');
  return { page, query: new URLSearchParams(query) };
}
