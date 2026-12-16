import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { ChevronLeft, ChevronRight, ImageOff, LayoutGrid, List, MoreHorizontal, Search } from 'lucide-react';
import { api } from '@/lib/api';
import { useSlot } from '@/lib/registry';
import { bytes, cn, date, errorText, num, pct } from '@/lib/utils';
import { useApi } from '@/hooks/useApi';
import { navigate, useRoute } from '@/hooks/useRoute';
import { useStore } from '@/hooks/useStore';
import type { ImageItem } from '@/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input, Select, Skeleton } from '@/components/ui/controls';
import { Dialog, DialogContent } from '@/components/ui/dialog';
import { Menu, MenuContent, MenuItem, MenuTrigger } from '@/components/ui/menu';
import { Table, TD, TH, THead, TR } from '@/components/ui/table';
import { Empty, ErrorState, StatusBadge } from '@/components/app/bits';

interface List { items: ImageItem[]; total: number; pages: number }
const VIEW = 'pixelcraft-media-view';
const stored = () => { try { return localStorage.getItem(VIEW) === 'grid' ? 'grid' : 'list'; } catch { return 'list'; } };

export default function Media() {
  const { query } = useRoute();
  const status = query.get('status') ?? '';
  const [view, setView] = useState<'grid' | 'list'>(stored);
  const [page, setPage] = useState(1);
  const [order, setOrder] = useState('date');
  const [text, setText] = useState('');
  const [search, setSearch] = useState('');
  const [busy, setBusy] = useState<Record<number, boolean>>({});
  const [detail, setDetail] = useState<number | null>(null);
  const { tick, ensureConsent, settings, refreshNotices } = useStore();
  useEffect(() => { const t = setTimeout(() => { setSearch(text); setPage(1); }, 300); return () => clearTimeout(t); }, [text]);
  useEffect(() => setPage(1), [status, order]);
  const { data, setData, error, loading, reload } = useApi<List>(`images?page=${page}&per_page=24&status=${status}&orderby=${order}&search=${encodeURIComponent(search)}`);
  useEffect(() => { if (tick) void reload(); }, [tick, reload]);

  const run = async (i: ImageItem, path: string, done: string) => {
    if (path.endsWith('/optimize') && !(await ensureConsent())) return;
    setBusy((b) => ({ ...b, [i.id]: true }));
    try {
      const r = await api<{ result: { status: string; message: string; saved: number }; image: ImageItem }>(path, 'POST');
      setData((d) => d && { ...d, items: d.items.map((x) => (x.id === i.id ? r.image : x)) });
      if (r.result.status === 'skipped') toast(r.result.message || 'Nothing to improve for this image.');
      else toast.success(r.result.saved ? `${done}. ${bytes(r.result.saved)} saved.` : `${done}.`);
    } catch (e) {
      toast.error(errorText(e));
      void reload();
    } finally {
      setBusy((b) => ({ ...b, [i.id]: false }));
      refreshNotices();
    }
  };
  const pickView = (v: 'grid' | 'list') => { setView(v); try { localStorage.setItem(VIEW, v); } catch { /* private mode */ } };
  const props = { run, busy, webp: settings.webp_enabled, open: setDetail };

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-2">
        <div className="relative min-w-48 flex-1 sm:max-w-72">
          <Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-muted-foreground" />
          <Input type="search" aria-label="Search images" placeholder="Search by name" className="!pl-9" value={text} onChange={(e) => setText(e.target.value)} />
        </div>
        <Select label="Status" className="w-36" value={status || 'all'} onChange={(v) => navigate(v === 'all' ? 'media' : `media?status=${v}`)} options={[{ value: 'all', label: 'All images' }, { value: 'optimized', label: 'Optimized' }, { value: 'pending', label: 'Pending' }, { value: 'failed', label: 'Failed' }, { value: 'skipped', label: 'Skipped' }]} />
        <Select label="Sort by" className="w-44" value={order} onChange={setOrder} options={[{ value: 'date', label: 'Newest first' }, { value: 'saved', label: 'Most saved' }, { value: 'optimized', label: 'Recently optimized' }]} />
        <div className="ml-auto flex rounded-md border border-input bg-background p-0.5" role="group" aria-label="View">
          {([['list', List, 'List view'], ['grid', LayoutGrid, 'Grid view']] as const).map(([v, I, l]) => (
            <button key={v} type="button" aria-label={l} aria-pressed={view === v} onClick={() => pickView(v)} className={cn('flex size-8 items-center justify-center rounded', view === v ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground')}><I className="size-4" /></button>
          ))}
        </div>
      </div>

      {error && !data ? <Card><ErrorState message={error.message} retry={reload} /></Card>
        : !data ? <div className="grid gap-3">{Array.from({ length: 6 }, (_, i) => <Skeleton key={i} className="h-14" />)}</div>
          : data.items.length === 0 ? <Card><Empty icon={ImageOff} title="No images found" text={search || status ? 'Try another search or filter.' : 'JPEG, PNG, WebP and GIF files from your media library appear here.'} /></Card>
            : <div className={cn('transition-opacity', loading && 'opacity-60')}>{view === 'list' ? <ListView items={data.items} {...props} /> : <GridView items={data.items} {...props} />}</div>}

      {data && data.total > 0 && (
        <div className="flex items-center justify-between text-[13px] text-muted-foreground">
          <span className="tabular">{num(data.total)} {data.total === 1 ? 'image' : 'images'}</span>
          {data.pages > 1 && <div className="flex items-center gap-2"><span className="tabular">Page {page} of {num(data.pages)}</span><Button variant="outline" size="icon-sm" aria-label="Previous page" disabled={page <= 1} onClick={() => setPage(page - 1)}><ChevronLeft /></Button><Button variant="outline" size="icon-sm" aria-label="Next page" disabled={page >= data.pages} onClick={() => setPage(page + 1)}><ChevronRight /></Button></div>}
        </div>
      )}
      <Detail id={detail} close={() => setDetail(null)} />
    </div>
  );
}

interface ViewProps { items: ImageItem[]; run: (i: ImageItem, path: string, done: string) => Promise<void>; busy: Record<number, boolean>; webp: boolean; open: (id: number) => void }

const Copies = ({ i }: { i: ImageItem }) => (
  <span className="flex gap-1">
    {i.webp === 'converted' && <Badge variant="outline">WebP</Badge>}
    {i.avif === 'converted' && <Badge variant="outline">AVIF</Badge>}
    {i.webp !== 'converted' && i.avif !== 'converted' && <span className="text-muted-foreground">—</span>}
  </span>
);

function Actions({ i, run, busy, webp, open }: { i: ImageItem } & Omit<ViewProps, 'items'>) {
  const ProItems = useSlot('media:menu');
  return (
    <div className="flex items-center justify-end gap-1">
      {i.status !== 'optimized' && <Button size="sm" variant="outline" loading={busy[i.id]} onClick={() => void run(i, `images/${i.id}/optimize`, 'Optimized')}>{i.status === 'failed' ? 'Retry' : 'Optimize'}</Button>}
      <Menu>
        <MenuTrigger asChild><Button size="icon-sm" variant="ghost" aria-label={`More actions for ${i.title || i.filename}`} loading={i.status === 'optimized' && busy[i.id]}>{!(i.status === 'optimized' && busy[i.id]) && <MoreHorizontal />}</Button></MenuTrigger>
        <MenuContent>
          <MenuItem onSelect={() => open(i.id)}>View details</MenuItem>
          {webp && i.webp !== 'converted' && /jpeg|png/.test(i.mime) && <MenuItem onSelect={() => void run(i, `images/${i.id}/webp`, 'Converted to WebP')}>Convert to WebP</MenuItem>}
          {ProItems && <ProItems image={i} run={run} />}
          <MenuItem onSelect={() => { window.location.href = i.edit; }}>Open in WordPress</MenuItem>
        </MenuContent>
      </Menu>
    </div>
  );
}

function ListView({ items, ...p }: ViewProps) {
  return (
    <Card>
      <Table>
        <THead><TR><TH>Image</TH><TH>Status</TH><TH className="text-right">Original</TH><TH className="text-right">Optimized</TH><TH className="text-right">Saved</TH><TH>Copies</TH><TH><span className="sr-only">Actions</span></TH></TR></THead>
        <tbody>
          {items.map((i) => (
            <TR key={i.id}>
              <TD>
                <button type="button" className="flex items-center gap-3 text-left" onClick={() => p.open(i.id)}>
                  {i.thumb ? <img src={i.thumb} alt="" loading="lazy" className="size-10 shrink-0 rounded object-cover" /> : <span className="size-10 shrink-0 rounded bg-secondary" />}
                  <span className="min-w-0"><span className="block max-w-56 truncate font-medium">{i.title || i.filename}</span><span className="block text-xs text-muted-foreground">{i.width} × {i.height} · {i.mime.replace('image/', '').toUpperCase()}</span></span>
                </button>
              </TD>
              <TD><StatusBadge status={i.status} />{i.message && i.status !== 'optimized' && <p className="mt-1 max-w-56 text-xs text-muted-foreground">{i.message}</p>}</TD>
              <TD className="tabular whitespace-nowrap text-right">{bytes(i.original_size)}</TD>
              <TD className="tabular whitespace-nowrap text-right">{i.status === 'optimized' ? bytes(i.optimized_size) : '—'}</TD>
              <TD className="tabular whitespace-nowrap text-right">{i.status === 'optimized' ? <><span className="font-medium">{pct(i.ratio)}</span><span className="block text-xs text-muted-foreground">{bytes(i.saved)}</span></> : '—'}</TD>
              <TD><Copies i={i} /></TD>
              <TD><Actions i={i} {...p} /></TD>
            </TR>
          ))}
        </tbody>
      </Table>
    </Card>
  );
}

function GridView({ items, ...p }: ViewProps) {
  return (
    <div className="grid grid-cols-[repeat(auto-fill,minmax(210px,1fr))] gap-4">
      {items.map((i) => (
        <Card key={i.id} className="overflow-hidden">
          <button type="button" className="relative block aspect-[4/3] w-full bg-secondary" onClick={() => p.open(i.id)} aria-label={`Details of ${i.title || i.filename}`}>
            {i.thumb && <img src={i.thumb} alt="" loading="lazy" className="size-full object-cover" />}
            <span className="absolute left-2 top-2 rounded-full bg-background"><StatusBadge status={i.status} /></span>
          </button>
          <div className="p-3">
            <p className="truncate text-sm font-medium">{i.title || i.filename}</p>
            <p className="tabular mt-0.5 text-xs text-muted-foreground">{i.status === 'optimized' ? `${bytes(i.original_size)} → ${bytes(i.optimized_size)} (${pct(i.ratio)} smaller)` : i.message || bytes(i.original_size)}</p>
            <div className="mt-2 flex items-center justify-between"><Copies i={i} /><Actions i={i} {...p} /></div>
          </div>
        </Card>
      ))}
    </div>
  );
}

function Detail({ id, close }: { id: number | null; close: () => void }) {
  const { data } = useApi<ImageItem>(id ? `images/${id}` : null);
  const i = data && data.id === id ? data : null;
  return (
    <Dialog open={id !== null} onOpenChange={(o) => !o && close()}>
      <DialogContent wide title={i ? i.title || i.filename : 'Image details'} description={i ? `${i.filename} · ${i.width} × ${i.height} · added ${date(i.date)}` : undefined}>
        {!i ? <Skeleton className="h-48" /> : (
          <>
            <dl className="grid grid-cols-2 gap-4 rounded-md border p-4 text-sm sm:grid-cols-4">
              {[['Original', bytes(i.original_size)], ['Optimized', i.status === 'optimized' ? bytes(i.optimized_size) : '—'], ['Saved', i.status === 'optimized' ? `${bytes(i.saved)} (${pct(i.ratio)})` : '—'], ['Method', i.mode ? i.mode[0].toUpperCase() + i.mode.slice(1) : '—'], ['WebP copies', i.webp_size ? bytes(i.webp_size) : '—'], ['AVIF copies', i.avif_size ? bytes(i.avif_size) : '—'], ['Backup', i.backup ? 'Yes' : 'No'], ['Optimized on', date(i.optimized_at)]].map(([k, v]) => <div key={k}><dt className="text-xs text-muted-foreground">{k}</dt><dd className="tabular font-medium">{v}</dd></div>)}
            </dl>
            {i.message && <p className="mt-3 text-[13px] text-muted-foreground">{i.message}</p>}
            {!!i.files?.length && (
              <div className="-mx-5 mt-3">
                <Table>
                  <THead><TR><TH>File</TH><TH className="text-right">Before</TH><TH className="text-right">After</TH><TH className="text-right">WebP</TH><TH className="text-right">AVIF</TH></TR></THead>
                  <tbody>{i.files.map((f) => <TR key={f.name}><TD><span className="font-medium">{f.size || 'file'}</span><span className="block max-w-64 truncate text-xs text-muted-foreground">{f.name}</span></TD><TD className="tabular text-right">{bytes(f.before)}</TD><TD className="tabular text-right">{bytes(f.after)}</TD><TD className="tabular text-right">{f.webp ? bytes(f.webp) : '—'}</TD><TD className="tabular text-right">{f.avif ? bytes(f.avif) : '—'}</TD></TR>)}</tbody>
                </Table>
              </div>
            )}
          </>
        )}
      </DialogContent>
    </Dialog>
  );
}
