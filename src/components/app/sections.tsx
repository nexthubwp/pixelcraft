import { useState } from 'react';
import type { Draft } from '@/hooks/useDraft';
import { useStore } from '@/hooks/useStore';
import { useDraft } from '@/hooks/useDraft';
import type { Settings } from '@/types';
import { Card, CardHeader } from '@/components/ui/card';
import { Select, Textarea } from '@/components/ui/controls';
import { cn } from '@/lib/utils';
import { NumberRow, Row, SaveBar, SliderRow, SwitchRow } from './bits';

type P = { d: Draft<Settings> };

export function useSettingsDraft() {
  const { settings, saveSettings } = useStore();
  return useDraft(settings, saveSettings);
}

const FORMATS = [['jpeg', 'JPEG'], ['png', 'PNG'], ['webp', 'WebP'], ['gif', 'GIF']] as const;

export const Section = ({ title, description, children }: { title: string; description?: string; children: React.ReactNode }) => (
  <Card><CardHeader title={title} description={description} className="pb-4 [&+*]:border-t" /><div>{children}</div></Card>
);

/** Text area for lists, one entry per line. */
export function LinesRow({ label, help, value, onChange, placeholder, id }: { label: string; help: string; value: string[]; onChange: (v: string[]) => void; placeholder: string; id: string }) {
  const [text, setText] = useState<string | null>(null);
  return (
    <Row label={label} help={help} htmlFor={id} stack>
      <Textarea id={id} rows={3} spellCheck={false} placeholder={placeholder} value={text ?? value.join('\n')} onChange={(e) => { setText(e.target.value); onChange(e.target.value.split('\n').map((l) => l.trim()).filter(Boolean)); }} onBlur={() => setText(null)} />
    </Row>
  );
}

export function GeneralSection({ d }: P) {
  const { ensureConsent } = useStore();
  const s = d.draft;
  return (
    <Section title="General">
      <SwitchRow label="Optimize new uploads automatically" help="New images are optimized in the background right after the upload." checked={s.auto_optimize} onChange={async (v) => { if (!v || (await ensureConsent())) d.set({ auto_optimize: v }); }} />
      <SwitchRow label="Include thumbnails" help="Also process every size WordPress and your theme create. Visitors mostly see these." checked={s.optimize_thumbnails} onChange={(v) => d.set({ optimize_thumbnails: v })} />
      <Row label="Formats to optimize">
        <div className="flex gap-1.5">
          {FORMATS.map(([id, label]) => {
            const on = s.formats.includes(id);
            return <button key={id} type="button" aria-pressed={on} onClick={() => d.set({ formats: FORMATS.map((f) => f[0]).filter((f) => (f === id ? !on : s.formats.includes(f))) })} className={cn('h-8 rounded-md border px-3 text-[13px] font-medium transition-colors', on ? 'border-primary bg-primary text-primary-foreground' : 'border-input text-muted-foreground hover:bg-accent')}>{label}</button>;
          })}
        </div>
      </Row>
      <SwitchRow label="Clean SVG uploads" help="Removes scripts and outside links from SVG files. PixelCraft does not switch SVG uploads on." checked={s.sanitize_svg} onChange={(v) => d.set({ sanitize_svg: v })} />
    </Section>
  );
}

export function CompressionSection({ d }: P) {
  const s = d.draft;
  const lossy = s.mode === 'lossy';
  return (
    <Section title="Compression">
      <div className="grid gap-3 border-b p-5 sm:grid-cols-2" role="radiogroup" aria-label="Compression mode">
        {([['lossless', 'Lossless', 'Pixels stay exactly the same. JPEG files lose only hidden data such as camera details, so savings are small.'], ['lossy', 'Lossy', 'Much smaller files. Quality is reduced slightly, usually without a visible difference.']] as const).map(([v, t, h]) => (
          <button key={v} type="button" role="radio" aria-checked={s.mode === v} onClick={() => d.set({ mode: v })} className={cn('rounded-lg border p-4 text-left transition-colors', s.mode === v ? 'border-primary ring-1 ring-primary' : 'hover:bg-accent')}>
            <span className="flex items-center gap-2 text-sm font-medium"><span className={cn('flex size-4 items-center justify-center rounded-full border border-input', s.mode === v && 'border-primary')}>{s.mode === v && <span className="size-2 rounded-full bg-primary" />}</span>{t}</span>
            <span className="mt-1 block text-[13px] text-muted-foreground">{h}</span>
          </button>
        ))}
      </div>
      <SliderRow label="JPEG quality" help="80 to 85 suits most websites." value={s.jpeg_quality} onChange={(v) => d.set({ jpeg_quality: v })} min={40} max={100} disabled={!lossy} />
      <SliderRow label="WebP file quality" help="For WebP files you upload yourself." value={s.webp_input_quality} onChange={(v) => d.set({ webp_input_quality: v })} min={40} max={100} disabled={!lossy} />
      <SwitchRow label="Reduce PNG colours" help="Saves graphics and logos with up to 256 colours. Images that would look different stay lossless." checked={s.png_lossy} onChange={(v) => d.set({ png_lossy: v })} disabled={!lossy} />
    </Section>
  );
}

export function WebpSection({ d }: P) {
  const s = d.draft;
  return (
    <Section title="WebP" description="Creates a WebP copy next to each JPEG and PNG. The originals are never changed by this.">
      <SwitchRow label="Enable WebP" checked={s.webp_enabled} onChange={(v) => d.set({ webp_enabled: v })} />
      <SwitchRow label="Create copies automatically" help="Whenever an image is optimized." checked={s.webp_auto} onChange={(v) => d.set({ webp_auto: v })} disabled={!s.webp_enabled} />
      <SliderRow label="WebP quality" value={s.webp_quality} onChange={(v) => d.set({ webp_quality: v })} min={40} max={100} disabled={!s.webp_enabled} />
      <SwitchRow label="Show WebP to visitors" help="Browsers that support WebP load the smaller copy. All others get the original file." checked={s.webp_delivery} onChange={(v) => d.set({ webp_delivery: v })} disabled={!s.webp_enabled} />
    </Section>
  );
}

export function LazySection({ d }: P) {
  const s = d.draft;
  return (
    <Section title="Lazy loading" description="Images load only when visitors scroll to them. Uses the browser's own feature, without extra scripts.">
      <SwitchRow label="Enable lazy loading" help="Completes what WordPress does by itself, and leaves images alone that another plugin already handles." checked={s.lazy_enabled} onChange={(v) => d.set({ lazy_enabled: v })} />
      <SwitchRow label="Iframes and embedded videos" checked={s.lazy_iframes} onChange={(v) => d.set({ lazy_iframes: v })} disabled={!s.lazy_enabled} />
      <SwitchRow label="Load the logo right away" checked={s.lazy_skip_logo} onChange={(v) => d.set({ lazy_skip_logo: v })} disabled={!s.lazy_enabled} />
      <SwitchRow label="Load featured images right away" help="On single posts and pages, where they are usually at the top." checked={s.lazy_skip_featured} onChange={(v) => d.set({ lazy_skip_featured: v })} disabled={!s.lazy_enabled} />
      <LinesRow id="lazy-exclude" label="Exclude images" help="Images whose HTML contains one of these words load right away. One per line." placeholder={'hero-banner.jpg\nskip-lazy'} value={s.lazy_exclude} onChange={(v) => d.set({ lazy_exclude: v })} />
    </Section>
  );
}

export function ResizeSection({ d }: P) {
  const s = d.draft;
  return (
    <Section title="Image resizing" description="Photos from cameras and phones are often far larger than any screen. The proportions always stay the same.">
      <SwitchRow label="Resize oversized images" help="Applied when an image is optimized. Larger images are made smaller, never the other way round." checked={s.resize_enabled} onChange={(v) => d.set({ resize_enabled: v })} />
      <NumberRow id="rw" label="Maximum width" help="0 means no limit." value={s.resize_width} onChange={(v) => d.set({ resize_width: v })} max={10000} unit="pixels" disabled={!s.resize_enabled} />
      <NumberRow id="rh" label="Maximum height" help="0 means no limit." value={s.resize_height} onChange={(v) => d.set({ resize_height: v })} max={10000} unit="pixels" disabled={!s.resize_enabled} />
      <NumberRow id="rs" label="Leave small images alone" help="Skip images whose width and height are both below this value." value={s.resize_skip_below} onChange={(v) => d.set({ resize_skip_below: v })} max={10000} unit="pixels" disabled={!s.resize_enabled} />
    </Section>
  );
}

export function PerformanceSection({ d }: P) {
  const s = d.draft;
  return (
    <>
      <Section title="Performance" description="The defaults suit most servers. Lower them on small hosting plans.">
        <SwitchRow label="Background processing" help="Jobs continue when you close the dashboard." checked={s.background} onChange={(v) => d.set({ background: v })} />
        <NumberRow id="bs" label="Batch size" help="Memory is freed after this many images." value={s.batch_size} onChange={(v) => d.set({ batch_size: v })} min={1} max={50} unit="images" />
        <NumberRow id="tl" label="Time per run" help="How long one background request may work before the next one takes over." value={s.time_limit} onChange={(v) => d.set({ time_limit: v })} min={5} max={55} unit="seconds" />
        <NumberRow id="mp" label="Largest image" help="Bigger images are skipped, because decoding them needs a lot of memory." value={s.max_megapixels} onChange={(v) => d.set({ max_megapixels: v })} min={5} max={250} unit="MP" />
      </Section>
      <div className="mt-6">
        <Section title="Data">
          <NumberRow id="ld" label="Keep the log for" value={s.log_days} onChange={(v) => d.set({ log_days: v })} min={1} max={365} unit="days" />
          <SwitchRow label="Delete data on uninstall" help="Removes settings, history and WebP copies when PixelCraft is deleted. Your images always stay." checked={s.delete_data} onChange={(v) => d.set({ delete_data: v })} />
          <Row label="Permission to replace files" help="Without it, PixelCraft does not change any image file.">
            <Select label="Permission to replace files" className="w-52" value={s.replace_consent || 'none'} onChange={(v) => d.set({ replace_consent: v === 'none' ? '' : (v as 'replace') })} options={[{ value: 'none', label: 'Not allowed' }, { value: 'backup', label: 'Only with a backup (Pro)' }, { value: 'replace', label: 'Allowed' }]} />
          </Row>
        </Section>
      </div>
    </>
  );
}

export { SaveBar };
