import { useEffect, useState, type ReactNode } from 'react';
import { AlertTriangle, ArrowRight, Check, FileImage, ImageDown, Images, Layers, X } from 'lucide-react';
import { useApi } from '@/hooks/useApi';
import { useStore } from '@/hooks/useStore';
import { navigate } from '@/hooks/useRoute';
import { useSlot } from '@/lib/registry';
import { bytes, cn, dateTime, num, pct } from '@/lib/utils';
import type { Day, ImageItem, ImageStatus, Stats, System } from '@/types';
import { Button } from '@/components/ui/button';
import { ProBadge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Select, Skeleton } from '@/components/ui/controls';
import { Table, TD, TH, THead, TR } from '@/components/ui/table';
import { DayChart } from '@/components/app/Charts';
import { Empty, ErrorState, STATUS, StatusBadge } from '@/components/app/bits';

interface Data { stats: Stats; activity: Day[]; recent: ImageItem[] }

export default function Overview() {
  const [days, setDays] = useState('30');
  const { data, error, reload } = useApi<Data>(`overview?days=${days}`);
  const { data: sys } = useApi<System>('system');
  const { tick, startJob, consent, ensureConsent, pro } = useStore();
  const ProLinks = useSlot('overview:links');
  useEffect(() => { if (tick) void reload(); }, [tick, reload]);

  if (error && !data) return <Card><ErrorState message={error.message} retry={reload} /></Card>;
  if (!data) return <div className="space-y-6"><Skeleton className="h-28" /><div className="grid gap-6 lg:grid-cols-2"><Skeleton className="h-72" /><Skeleton className="h-72" /></div><Skeleton className="h-64" /></div>;
  const s = data.stats;

  return (
    <div className="space-y-6">
      {!consent && (
        <Card className="flex flex-wrap items-center justify-between gap-4 bg-primary px-5 py-4 text-primary-foreground">
          <div>
            <p className="font-semibold">PixelCraft is ready. One permission is missing.</p>
            <p className="mt-0.5 max-w-prose text-[13px] opacity-75">Optimizing replaces image files in your uploads folder. Nothing is changed until you allow it.</p>
          </div>
          <Button variant="secondary" onClick={() => void ensureConsent()}>Review and allow</Button>
        </Card>
      )}

      <Card className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5">
        <Metric label="Total images" value={num(s.total)} />
        <Metric label="Optimized images" value={num(s.optimized)} />
        <Metric label="Pending optimization" value={num(s.pending)} />
        <Metric label="Total space saved" value={bytes(s.saved)} />
        <Metric label="Library processed" value={pct(s.percent)} />
      </Card>

      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-[15px] font-semibold tracking-tight">Optimization activity</h2>
        <div className="flex items-center gap-2">
          {ProLinks && <ProLinks />}
          <Select label="Period" value={days} onChange={setDays} className="w-36" options={[{ value: '7', label: 'Last 7 days' }, { value: '30', label: 'Last 30 days' }, { value: '90', label: 'Last 90 days' }]} />
        </div>
      </div>
      <div className="!mt-3 grid gap-6 lg:grid-cols-2">
        <DayChart title="Images optimized" total={num(data.activity.reduce((a, d) => a + d.optimized, 0))} points={data.activity.map((d) => ({ day: d.day, value: d.optimized }))} format={num} empty="No images were optimized in this period." />
        <DayChart title="Space saved" total={bytes(data.activity.reduce((a, d) => a + d.saved, 0))} points={data.activity.map((d) => ({ day: d.day, value: d.saved }))} format={bytes} empty="No space was saved in this period." />
      </div>

      <div className="grid items-start gap-6 lg:grid-cols-[1fr_320px]">
        <div className="space-y-6">
          <Card>
            <CardHeader title="Recently optimized" action={data.recent.length > 0 && <Button variant="link" size="inline" className="text-[13px]" onClick={() => navigate('media?status=optimized')}>View all<ArrowRight /></Button>} />
            {data.recent.length === 0 ? (
              <Empty icon={Images} title="No optimized images yet" text="Start with your whole library, or pick single images in the Media Library." action={<Button size="sm" onClick={() => navigate('bulk')}>Open Bulk Optimize</Button>} />
            ) : (
              <div className="pb-1 pt-2">
                <Table>
                  <THead><TR><TH>Image</TH><TH className="text-right">Original</TH><TH className="text-right">Optimized</TH><TH className="text-right">Saved</TH><TH>Status</TH><TH>Date</TH></TR></THead>
                  <tbody>
                    {data.recent.map((i) => (
                      <TR key={i.id}>
                        <TD><a href={i.edit} className="flex items-center gap-3"><img src={i.thumb} alt="" className="size-9 rounded object-cover" loading="lazy" /><span className="max-w-44 truncate font-medium">{i.title || i.filename}</span></a></TD>
                        <TD className="tabular text-right">{bytes(i.original_size)}</TD>
                        <TD className="tabular text-right">{bytes(i.optimized_size)}</TD>
                        <TD className="tabular text-right font-medium">{pct(i.ratio)}</TD>
                        <TD><StatusBadge status={i.status} /></TD>
                        <TD className="whitespace-nowrap text-muted-foreground">{dateTime(i.optimized_at)}</TD>
                      </TR>
                    ))}
                  </tbody>
                </Table>
              </div>
            )}
          </Card>
          <div className="grid gap-6 md:grid-cols-2">
            <StatusCard stats={s} />
            <StorageCard stats={s} />
          </div>
        </div>

        <div className="space-y-6">
          <Card>
            <CardHeader title="Quick actions" />
            <div className="p-2.5">
              <Action icon={<Layers />} label="Bulk optimize" onClick={() => { void startJob('optimize').then((ok) => ok && navigate('bulk')); }} />
              <Action icon={<FileImage />} label="Convert to WebP" onClick={() => { void startJob('webp').then((ok) => ok && navigate('bulk')); }} />
              <Action icon={<FileImage />} label="Convert to AVIF" pro={!pro?.access} onClick={() => navigate('formats')} />
              <Action icon={<ImageDown />} label="Configure lazy load" onClick={() => navigate('lazy-load')} />
            </div>
          </Card>
          <Card>
            <CardHeader title="System status" action={<Button variant="link" size="inline" className="text-[13px]" onClick={() => navigate('tools')}>Details</Button>} />
            <ul className="space-y-2.5 p-5 pt-3">
              {sys ? sys.checks.filter((c) => ['php', 'gd', 'imagick', 'webp', 'avif', 'uploads', 'background'].includes(c.id)).map((c) => (
                <li key={c.id} className="flex items-center justify-between gap-4 text-[13px]"><span className="flex items-center gap-2"><StateIcon state={c.state} />{c.label}</span><span className="truncate text-right text-muted-foreground">{c.value}</span></li>
              )) : Array.from({ length: 7 }, (_, i) => <Skeleton key={i} className="h-5" />)}
            </ul>
          </Card>
        </div>
      </div>
    </div>
  );
}

const Metric = ({ label, value }: { label: string; value: string }) => (
  <div className="border-b border-r px-5 py-4 last:border-r-0 sm:[&:nth-child(3n)]:border-r-0 lg:border-b-0 lg:[&:nth-child(3n)]:border-r lg:[&:nth-child(5)]:border-r-0 max-sm:[&:nth-child(2n)]:border-r-0">
    <p className="text-[13px] text-muted-foreground">{label}</p>
    <p className="tabular mt-1 text-2xl font-semibold tracking-tight">{value}</p>
  </div>
);

const Action = ({ icon, label, onClick, pro }: { icon: ReactNode; label: string; onClick: () => void; pro?: boolean }) => (
  <button type="button" onClick={onClick} className="flex h-10 w-full items-center gap-3 rounded-md px-2.5 text-left text-sm transition-colors hover:bg-accent [&_svg]:size-4">
    {icon}<span className="flex-1">{label}</span>{pro ? <ProBadge className="text-muted-foreground" /> : <ArrowRight className="text-muted-foreground" />}
  </button>
);

export function StateIcon({ state }: { state: 'ok' | 'warn' | 'bad' }) {
  const I = { ok: Check, warn: AlertTriangle, bad: X }[state];
  return <I aria-label={{ ok: 'OK', warn: 'Limited', bad: 'Problem' }[state]} className={cn('size-4 shrink-0', { ok: 'text-emerald-700', warn: 'text-amber-600', bad: 'text-red-600' }[state])} />;
}

function StatusCard({ stats }: { stats: Stats }) {
  const rows: [ImageStatus, string][] = [['optimized', 'bg-zinc-900'], ['skipped', 'bg-zinc-400'], ['pending', 'bg-zinc-200'], ['failed', 'bg-red-600']];
  return (
    <Card>
      <CardHeader title="Optimization status" />
      <CardContent className="pt-4">
        <div className="flex h-2.5 gap-0.5 overflow-hidden rounded-full bg-secondary" aria-hidden>
          {rows.map(([k, c]) => stats[k] > 0 && <span key={k} className={cn('min-w-1', c)} style={{ flexGrow: stats[k] }} />)}
        </div>
        <ul className="mt-4 space-y-1">
          {rows.map(([k, c]) => (
            <li key={k}>
              <a href={`#/media?status=${k}`} className="-mx-2 flex h-8 items-center gap-2.5 rounded-md px-2 text-[13px] hover:bg-accent"><span className={cn('size-2.5 rounded-sm', c)} /><span className="flex-1">{STATUS[k].label}</span><span className="tabular font-medium">{num(stats[k])}</span></a>
            </li>
          ))}
        </ul>
      </CardContent>
    </Card>
  );
}

function StorageCard({ stats }: { stats: Stats }) {
  const share = stats.original_size ? (stats.optimized_size / stats.original_size) * 100 : 0;
  return (
    <Card>
      <CardHeader title="Storage savings" />
      <CardContent className="pt-4">
        {stats.original_size === 0 ? <p className="py-8 text-center text-[13px] text-muted-foreground">Savings appear after the first optimized image.</p> : (
          <>
            <p className="tabular text-2xl font-semibold tracking-tight">{bytes(stats.saved)} <span className="text-sm font-medium text-muted-foreground">{pct(stats.saved_percent)} smaller</span></p>
            <div className="mt-4 space-y-3 text-[13px]">
              <div><div className="flex justify-between"><span>Original files</span><span className="tabular font-medium">{bytes(stats.original_size)}</span></div><div className="mt-1.5 h-2.5 rounded bg-zinc-300" /></div>
              <div><div className="flex justify-between"><span>Optimized files</span><span className="tabular font-medium">{bytes(stats.optimized_size)}</span></div><div className="mt-1.5 h-2.5 rounded bg-zinc-900" style={{ width: `${share}%` }} /></div>
            </div>
          </>
        )}
      </CardContent>
    </Card>
  );
}
