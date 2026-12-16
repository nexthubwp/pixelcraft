import { useState } from 'react';
import { toast } from 'sonner';
import { ChevronLeft, ChevronRight, RefreshCw, ScrollText } from 'lucide-react';
import { api } from '@/lib/api';
import { bytes, dateTime, errorText, num } from '@/lib/utils';
import { useApi } from '@/hooks/useApi';
import { useStore } from '@/hooks/useStore';
import type { Job, System } from '@/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardHeader } from '@/components/ui/card';
import { Select, Skeleton } from '@/components/ui/controls';
import { ConfirmDialog } from '@/components/ui/dialog';
import { Table, TD, TH, THead, TR } from '@/components/ui/table';
import { Empty, ErrorState } from '@/components/app/bits';
import { StateIcon } from './Overview';

interface Step { next: number; checked: number }

/** Run a tool that works in steps until the server says it is finished. */
async function steps<T extends Step>(path: string, onStep: (n: number) => void): Promise<T[]> {
  const out: T[] = [];
  let cursor = 0;
  do {
    const r = await api<T>(path, 'POST', { cursor });
    out.push(r);
    cursor = r.next;
    onStep(out.reduce((a, x) => a + x.checked, 0));
  } while (cursor);
  return out;
}
const sum = <T,>(list: T[], k: keyof T) => list.reduce((a, x) => a + Number(x[k]), 0);

export default function Tools() {
  const { ensureConsent, refreshJobs, touch, refreshNotices } = useStore();
  const [fresh, setFresh] = useState(0);
  const sys = useApi<System>(`system${fresh ? `?fresh=1&n=${fresh}` : ''}`);

  const tools: { title: string; text: string; button: string; run: (p: (n: number) => void) => Promise<string> }[] = [
    { title: 'Scan media library', text: 'Counts the images that still need work and finds entries whose file is missing.', button: 'Scan', run: async (p) => { const r = await steps<Step & { missing: number; pending?: number; pending_webp?: number }>('tools/scan', p); const l = r[r.length - 1]; await refreshJobs(); return `${num(sum(r, 'checked'))} images checked. ${num(l.pending ?? 0)} to optimize, ${num(l.pending_webp ?? 0)} to convert to WebP, ${num(sum(r, 'missing'))} files missing.`; } },
    { title: 'Rebuild optimization data', text: 'Compares the saved results with the files on disk. Use it after moving the site or regenerating thumbnails.', button: 'Rebuild', run: async (p) => { const r = await steps<Step & { fixed: number; removed: number }>('tools/rebuild', p); touch(); return `${num(sum(r, 'checked'))} records checked, ${num(sum(r, 'fixed'))} corrected, ${num(sum(r, 'removed'))} removed.`; } },
    { title: 'Retry failed images', text: 'Puts every image that failed back into the queue.', button: 'Retry', run: async () => { if (!(await ensureConsent())) return ''; const j = await api<Job>('tools/retry-failed', 'POST'); await refreshJobs(); return `${num(j.total)} images queued.`; } },
    { title: 'Clean temporary files', text: 'Deletes leftovers of interrupted work from the temporary folder.', button: 'Clean', run: async () => { const r = await api<{ files: number; bytes: number }>('tools/clean-temp', 'POST'); return r.files ? `${num(r.files)} files deleted, ${bytes(r.bytes)} freed.` : 'There was nothing to clean.'; } },
  ];

  return (
    <div className="space-y-6">
      <div className="grid items-start gap-6 lg:grid-cols-2">
        <Card>
          <CardHeader title="System status" description="Measured on this server." action={<Button variant="outline" size="sm" loading={sys.loading} onClick={() => setFresh((n) => n + 1)}>{!sys.loading && <RefreshCw />}Check again</Button>} />
          {sys.error && !sys.data ? <ErrorState message={sys.error.message} retry={sys.reload} /> : (
            <ul className="mt-3 border-t">
              {sys.data ? sys.data.checks.map((c) => (
                <li key={c.id} className="border-b px-5 py-2.5 last:border-b-0">
                  <div className="flex items-center justify-between gap-4 text-sm"><span className="flex items-center gap-2.5"><StateIcon state={c.state} />{c.label}</span><span className="text-right text-muted-foreground">{c.value}</span></div>
                  {c.help && <p className="ml-[26px] mt-0.5 text-[13px] text-muted-foreground">{c.help}</p>}
                </li>
              )) : Array.from({ length: 8 }, (_, i) => <li key={i} className="px-5 py-2.5"><Skeleton className="h-5" /></li>)}
            </ul>
          )}
        </Card>
        <Card>{tools.map((t) => <ToolRow key={t.title} {...t} done={refreshNotices} />)}</Card>
      </div>
      <Logs />
    </div>
  );
}

function ToolRow({ title, text, button, run, done }: { title: string; text: string; button: string; run: (p: (n: number) => void) => Promise<string>; done: () => void }) {
  const [busy, setBusy] = useState(false);
  const [n, setN] = useState(0);
  const [result, setResult] = useState('');
  const go = async () => {
    setBusy(true); setResult(''); setN(0);
    try { setResult(await run(setN)); } catch (e) { setResult(''); toast.error(errorText(e)); } finally { setBusy(false); done(); }
  };
  return (
    <div className="flex items-start justify-between gap-6 border-b px-5 py-4 last:border-b-0">
      <div className="min-w-0"><h2 className="text-sm font-medium">{title}</h2><p className="mt-0.5 text-[13px] text-muted-foreground">{text}</p><p role="status" className="mt-1.5 text-[13px] font-medium empty:hidden">{busy && n ? `${num(n)} checked` : result}</p></div>
      <Button variant="outline" size="sm" loading={busy} onClick={() => void go()}>{button}</Button>
    </div>
  );
}

interface Log { id: number; level: string; event: string; title: string; message: string; bytes_before: number; bytes_after: number; created_at: string }
const EVENT: Record<string, string> = { optimized: 'Optimized', optimize_failed: 'Optimization failed', webp_converted: 'Converted to WebP', webp_failed: 'WebP failed', avif_converted: 'Converted to AVIF', avif_failed: 'AVIF failed', job_started: 'Job started', job_completed: 'Job completed', crashed: 'Processing stopped', restored: 'Restored', restore_failed: 'Restore failed', auto_retry: 'Automatic retry', schedule_skipped: 'Schedule skipped', backups_deleted: 'Backups deleted', pro_locked: 'Pro locked', pro_unlocked: 'Pro unlocked' };

function Logs() {
  const [level, setLevel] = useState('all');
  const [page, setPage] = useState(1);
  const [clear, setClear] = useState(false);
  const { data, error, reload } = useApi<{ items: Log[]; total: number; pages: number }>(`logs?page=${page}&per_page=20${level === 'all' ? '' : `&level=${level}`}`);
  return (
    <Card>
      <CardHeader title="Optimization log" action={<div className="flex gap-2"><Select label="Filter log" className="h-8 w-32" value={level} onChange={(v) => { setLevel(v); setPage(1); }} options={[{ value: 'all', label: 'All events' }, { value: 'error', label: 'Errors only' }]} /><Button variant="ghost" size="sm" disabled={!data?.total} onClick={() => setClear(true)}>Clear log</Button></div>} />
      {error ? <ErrorState message={error.message} retry={reload} /> : !data ? <div className="p-5"><Skeleton className="h-40" /></div> : data.items.length === 0 ? <Empty icon={ScrollText} title="The log is empty" /> : (
        <div className="pb-1 pt-2">
          <Table>
            <THead><TR><TH>Time</TH><TH>Event</TH><TH>Image</TH><TH>Details</TH></TR></THead>
            <tbody>{data.items.map((l) => <TR key={l.id}><TD className="whitespace-nowrap text-muted-foreground">{dateTime(l.created_at)}</TD><TD className="whitespace-nowrap">{l.level === 'error' ? <Badge variant="danger">{EVENT[l.event] ?? l.event}</Badge> : EVENT[l.event] ?? l.event}</TD><TD><span className="block max-w-48 truncate">{l.title || '—'}</span></TD><TD className="text-muted-foreground">{l.message || (l.bytes_before ? `${bytes(l.bytes_before)} → ${bytes(l.bytes_after)}` : '—')}</TD></TR>)}</tbody>
          </Table>
          {data.pages > 1 && <div className="flex items-center justify-end gap-2 border-t px-5 py-3 text-[13px] text-muted-foreground"><span className="tabular">Page {page} of {data.pages}</span><Button variant="outline" size="icon-sm" aria-label="Previous page" disabled={page <= 1} onClick={() => setPage(page - 1)}><ChevronLeft /></Button><Button variant="outline" size="icon-sm" aria-label="Next page" disabled={page >= data.pages} onClick={() => setPage(page + 1)}><ChevronRight /></Button></div>}
        </div>
      )}
      <ConfirmDialog open={clear} onOpenChange={setClear} title="Clear the log?" description="Statistics and image results stay. Only the list of events is deleted." confirm="Clear log" destructive onConfirm={async () => { await api('logs', 'DELETE'); await reload(); }} />
    </Card>
  );
}
