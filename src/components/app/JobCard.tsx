import { useEffect, useState } from 'react';
import { Pause, Play, RotateCw, X } from 'lucide-react';
import { api } from '@/lib/api';
import { bytes, num } from '@/lib/utils';
import type { Job } from '@/types';
import { useStore } from '@/hooks/useStore';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Progress } from '@/components/ui/controls';
import { ConfirmDialog } from '@/components/ui/dialog';

const SOURCE: Record<string, string> = { upload: 'New uploads', schedule: 'Scheduled' };

export function JobCard({ job }: { job: Job }) {
  const { controlJob } = useStore();
  const [cancel, setCancel] = useState(false);
  const open = job.status === 'running' || job.status === 'paused';
  const facts: [string, string][] = [
    ['Processed', `${num(job.processed)} of ${num(job.total)}`],
    ['Remaining', num(open ? job.remaining : 0)],
    ['Failed', num(job.failed)],
    ...(job.type === 'optimize' ? [['Saved', bytes(job.saved)] as [string, string]] : []),
  ];
  return (
    <Card>
      <CardContent>
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="flex items-center gap-2">
            <h2 className="text-[15px] font-semibold tracking-tight">{job.label}</h2>
            {SOURCE[job.source] && <Badge variant="outline">{SOURCE[job.source]}</Badge>}
            <Badge variant={job.status === 'running' ? 'default' : job.status === 'paused' ? 'warning' : 'secondary'}>{{ running: 'Running', paused: 'Paused', completed: 'Completed', cancelled: 'Cancelled' }[job.status]}</Badge>
          </div>
          <div className="flex gap-2">
            {job.status === 'running' && <Button size="sm" variant="outline" onClick={() => void controlJob(job.id, 'pause')}><Pause />Pause</Button>}
            {job.status === 'paused' && <Button size="sm" onClick={() => void controlJob(job.id, 'resume')}><Play />Resume</Button>}
            {open && <Button size="sm" variant="ghost" onClick={() => setCancel(true)}><X />Cancel</Button>}
            {!open && job.failed > 0 && <Button size="sm" variant="outline" onClick={() => void controlJob(job.id, 'retry')}><RotateCw />Retry failed</Button>}
          </div>
        </div>
        <div className="mt-4 flex items-center gap-4">
          <Progress value={job.percent} label={`${job.label} progress`} />
          <span className="tabular w-12 text-right text-sm font-semibold">{Math.floor(job.percent)}%</span>
        </div>
        <dl className="mt-4 flex flex-wrap gap-x-10 gap-y-3">
          {facts.map(([k, v]) => <div key={k}><dt className="text-xs text-muted-foreground">{k}</dt><dd className="tabular text-sm font-medium">{v}</dd></div>)}
        </dl>
        {job.message && <p className="mt-4 rounded-md bg-amber-50 px-3 py-2 text-[13px] text-amber-900">{job.message}</p>}
        {job.failed > 0 && <Failures job={job} />}
      </CardContent>
      <ConfirmDialog open={cancel} onOpenChange={setCancel} title="Cancel this job?" description="Images that are already done stay as they are. The rest is not processed." confirm="Cancel job" destructive onConfirm={() => controlJob(job.id, 'cancel')} />
    </Card>
  );
}

function Failures({ job }: { job: Job }) {
  const [rows, setRows] = useState<{ id: number; title: string; error: string }[] | null>(null);
  const [open, setOpen] = useState(false);
  useEffect(() => {
    if (open) api<typeof rows>(`jobs/${job.id}/failures`).then(setRows).catch(() => setRows([]));
  }, [open, job.id, job.failed]);
  return (
    <div className="mt-4 border-t pt-3">
      <Button variant="link" size="inline" className="text-[13px]" aria-expanded={open} onClick={() => setOpen(!open)}>{open ? 'Hide' : 'Show'} failed images</Button>
      {open && <ul className="mt-2 max-h-56 space-y-2 overflow-y-auto text-[13px]">{rows?.map((r) => <li key={r.id}><span className="font-medium">{r.title || `#${r.id}`}</span> <span className="text-muted-foreground">{r.error}</span></li>)}</ul>}
    </div>
  );
}
