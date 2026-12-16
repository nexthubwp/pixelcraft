import { useEffect } from 'react';
import { History } from 'lucide-react';
import { useApi } from '@/hooks/useApi';
import { useStore } from '@/hooks/useStore';
import { useSlot } from '@/lib/registry';
import { bytes, dateTime, num } from '@/lib/utils';
import type { Job } from '@/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardHeader } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/controls';
import { Table, TD, TH, THead, TR } from '@/components/ui/table';
import { JobCard } from '@/components/app/JobCard';
import { Empty, ProNote } from '@/components/app/bits';

export default function Bulk() {
  const { jobs, startJob, settings, tick } = useStore();
  const { data: history, reload } = useApi<{ items: Job[] }>('jobs');
  const ProBulk = useSlot('bulk');
  const openCount = jobs?.open.length ?? 0;
  useEffect(() => { void reload(); }, [openCount, tick, reload]);
  if (!jobs) return <div className="space-y-6"><Skeleton className="h-40" /><Skeleton className="h-40" /></div>;
  const s = jobs.stats;
  const busy = (t: string) => jobs.open.some((j) => j.type === t && j.source !== 'upload');
  const visible = jobs.open.length ? jobs.open : jobs.last ? [jobs.last] : [];

  return (
    <div className="space-y-6">
      <Card>
        <StartRow
          title="Optimize pending images"
          text={jobs.counts.optimize ? `${num(jobs.counts.optimize)} of ${num(s.total)} images are waiting. Images that are already optimized are not touched again.` : s.total ? 'Every image in your library has been processed.' : 'Your media library has no images yet.'}
          button="Start optimizing"
          disabled={!jobs.counts.optimize || busy('optimize')}
          onClick={() => void startJob('optimize')}
        />
        <StartRow
          title="Convert to WebP"
          text={!settings.webp_enabled ? 'WebP is switched off in Settings.' : jobs.counts.webp ? `${num(jobs.counts.webp)} JPEG and PNG images have no WebP copy. Originals stay in place.` : 'Every JPEG and PNG image has been checked for WebP.'}
          button="Start converting"
          outline
          disabled={!settings.webp_enabled || !jobs.counts.webp || busy('webp')}
          onClick={() => void startJob('webp')}
        />
        {ProBulk && <ProBulk part="start" StartRow={StartRow} busy={busy} />}
      </Card>

      {visible.map((j) => <JobCard key={j.id} job={j} />)}

      {ProBulk ? <ProBulk part="extra" /> : <ProNote title="Scheduled optimization" text="Run jobs at a fixed time, retry failed images automatically and convert the whole library to AVIF." />}

      <Card>
        <CardHeader title="Job history" description={settings.background ? 'Jobs run on your server. You can close this page while they work.' : 'Background processing is off: keep this page open while a job runs.'} />
        {!history?.items.length ? <Empty icon={History} title="No jobs yet" /> : (
          <div className="pb-1 pt-2">
            <Table>
              <THead><TR><TH>Job</TH><TH>Started</TH><TH>Status</TH><TH className="text-right">Done</TH><TH className="text-right">Skipped</TH><TH className="text-right">Failed</TH><TH className="text-right">Saved</TH></TR></THead>
              <tbody>
                {history.items.map((j) => (
                  <TR key={j.id}>
                    <TD className="font-medium">{j.label}{j.source !== 'manual' && <span className="ml-2 text-xs font-normal text-muted-foreground">{j.source === 'upload' ? 'new uploads' : 'scheduled'}</span>}</TD>
                    <TD className="whitespace-nowrap text-muted-foreground">{dateTime(j.created_at)}</TD>
                    <TD><Badge variant={j.status === 'running' ? 'default' : j.status === 'paused' ? 'warning' : 'secondary'} className="capitalize">{j.status}</Badge></TD>
                    <TD className="tabular text-right">{num(j.done)}</TD><TD className="tabular text-right">{num(j.skipped)}</TD><TD className="tabular text-right">{num(j.failed)}</TD>
                    <TD className="tabular text-right">{j.type === 'optimize' ? bytes(j.saved) : '—'}</TD>
                  </TR>
                ))}
              </tbody>
            </Table>
          </div>
        )}
      </Card>
    </div>
  );
}

export function StartRow({ title, text, button, onClick, disabled, outline }: { title: string; text: string; button: string; onClick: () => void; disabled?: boolean; outline?: boolean }) {
  return (
    <div className="flex flex-wrap items-center justify-between gap-4 border-b px-5 py-4 last:border-b-0">
      <div className="min-w-0"><h2 className="text-sm font-medium">{title}</h2><p className="mt-0.5 max-w-prose text-[13px] text-muted-foreground">{text}</p></div>
      <Button variant={outline ? 'outline' : 'default'} disabled={disabled} onClick={onClick}>{button}</Button>
    </div>
  );
}
