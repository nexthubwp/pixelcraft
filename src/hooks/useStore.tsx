import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { api, app } from '@/lib/api';
import { errorText } from '@/lib/utils';
import type { Job, Jobs, Notice, ProState, Settings } from '@/types';
import { Dialog, DialogContent } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';

interface Store {
  settings: Settings;
  saveSettings: (s: Partial<Settings>) => Promise<Settings>;
  pro: ProState | null;
  setPro: (p: Partial<ProState>) => void;
  jobs: Jobs | null;
  refreshJobs: () => Promise<void>;
  startJob: (type: string) => Promise<boolean>;
  controlJob: (id: number, action: 'pause' | 'resume' | 'cancel' | 'retry') => Promise<void>;
  notices: Notice[];
  refreshNotices: () => void;
  consent: boolean;
  ensureConsent: () => Promise<boolean>;
  /** Goes up whenever images changed, so open lists reload. */
  tick: number;
  touch: () => void;
}

const Ctx = createContext<Store | null>(null);

export function useStore(): Store {
  const s = useContext(Ctx);
  if (!s) throw new Error('Store is missing');
  return s;
}

export function StoreProvider({ children }: { children: ReactNode }) {
  const [settings, setSettings] = useState(app.settings);
  const [pro, setProState] = useState(app.pro);
  const [jobs, setJobs] = useState<Jobs | null>(null);
  const [notices, setNotices] = useState<Notice[]>([]);
  const [tick, setTick] = useState(0);
  const [asking, setAsking] = useState<((ok: boolean) => void) | null>(null);
  const processed = useRef(-1);

  const touch = useCallback(() => setTick((t) => t + 1), []);
  const refreshNotices = useCallback(() => { api<Notice[]>('notices').then(setNotices).catch(() => undefined); }, []);

  const refreshJobs = useCallback(async () => {
    const j = await api<Jobs>('jobs/current');
    setJobs(j);
    const n = [...j.open, ...(j.last ? [j.last] : [])].reduce((a, x) => a + x.processed, 0);
    if (processed.current !== -1 && n !== processed.current) touch();
    processed.current = n;
  }, [touch]);

  const running = !!jobs?.open.some((j) => j.status === 'running' && j.remaining > 0);
  useEffect(() => {
    let stop = false;
    let timer = 0;
    const loop = async () => {
      if (!document.hidden) await refreshJobs().catch(() => undefined);
      if (!stop) timer = window.setTimeout(loop, running ? 2000 : 20000);
    };
    void loop();
    return () => { stop = true; window.clearTimeout(timer); };
  }, [refreshJobs, running]);
  useEffect(refreshNotices, [refreshNotices, settings, pro, running]);

  const saveSettings = useCallback(async (s: Partial<Settings>) => {
    const next = await api<Settings>('settings', 'POST', s);
    setSettings(next);
    return next;
  }, []);

  const backups = !!pro?.access && pro.settings.backup_enabled === true;
  const consent = settings.replace_consent === 'replace' || (settings.replace_consent === 'backup' && backups);
  const ensureConsent = useCallback(() => (consent ? Promise.resolve(true) : new Promise<boolean>((r) => setAsking(() => r))), [consent]);

  const startJob = useCallback(async (type: string) => {
    if (type === 'optimize' && !(await ensureConsent())) return false;
    try {
      const j = await api<Job>('jobs', 'POST', { type });
      toast.success(`${j.label}: ${j.total.toLocaleString()} ${j.total === 1 ? 'image' : 'images'} queued`);
      await refreshJobs();
      return true;
    } catch (e) {
      toast.error(errorText(e));
      return false;
    }
  }, [ensureConsent, refreshJobs]);

  const controlJob = useCallback(async (id: number, action: string) => {
    try {
      await api(`jobs/${id}/${action}`, 'POST');
    } catch (e) {
      toast.error(errorText(e));
    }
    await refreshJobs().catch(() => undefined);
  }, [refreshJobs]);

  const setPro = useCallback((p: Partial<ProState>) => setProState((o) => (o ? { ...o, ...p } : o)), []);

  const value = useMemo(
    () => ({ settings, saveSettings, pro, setPro, jobs, refreshJobs, startJob, controlJob, notices, refreshNotices, consent, ensureConsent, tick, touch }),
    [settings, saveSettings, pro, setPro, jobs, refreshJobs, startJob, controlJob, notices, refreshNotices, consent, ensureConsent, tick, touch],
  );

  const answer = async (choice: '' | 'replace' | 'backup') => {
    try {
      if (choice) await saveSettings({ replace_consent: choice });
      asking?.(!!choice);
      setAsking(null);
    } catch (e) {
      toast.error(errorText(e));
    }
  };

  return (
    <Ctx.Provider value={value}>
      {children}
      <Dialog open={!!asking} onOpenChange={(o) => !o && void answer('')}>
        <DialogContent
          title="Allow PixelCraft to replace image files?"
          description={
            backups
              ? 'Optimizing replaces the files in your uploads folder with smaller versions. Your originals are backed up first, and you can restore them at any time.'
              : 'Optimizing replaces the files in your uploads folder with smaller versions. The old files are not kept, so make a backup of your site first if you may want them back.'
          }
          footer={
            <>
              <Button variant="outline" onClick={() => void answer('')}>Not now</Button>
              {backups ? <Button onClick={() => void answer('backup')}>Allow with backups</Button> : <Button onClick={() => void answer('replace')}>Allow replacing</Button>}
            </>
          }
        />
      </Dialog>
    </Ctx.Provider>
  );
}
