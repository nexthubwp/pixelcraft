import { useSlot } from '@/lib/registry';
import { num } from '@/lib/utils';
import { useApi } from '@/hooks/useApi';
import { useStore } from '@/hooks/useStore';
import type { System } from '@/types';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { LazySection, ResizeSection, SaveBar, useSettingsDraft, WebpSection } from '@/components/app/sections';
import { ProNote } from '@/components/app/bits';

export function LazyLoad() {
  const d = useSettingsDraft();
  const Pro = useSlot('lazy');
  return <div className="max-w-3xl space-y-6"><LazySection d={d} /><SaveBar draft={d} />{Pro ? <Pro /> : <ProNote title="Advanced exclusions" text="Exclude images by ID, CSS class or CSS selector, and keep everything above the fold loading right away." />}</div>;
}

export function Resizing() {
  const d = useSettingsDraft();
  const Pro = useSlot('resize');
  return <div className="max-w-3xl space-y-6"><ResizeSection d={d} /><SaveBar draft={d} />{Pro ? <Pro /> : <ProNote title="Resizing rules" text="Set different dimensions by file type, file name or content type, with cropping and sharpening." />}</div>;
}

export function Formats() {
  const d = useSettingsDraft();
  const { jobs, startJob } = useStore();
  const { data: sys } = useApi<System>('system');
  const Pro = useSlot('formats');
  const s = jobs?.stats;
  return (
    <div className="max-w-3xl space-y-6">
      {sys && !sys.webp && <Card className="border-amber-300 bg-amber-50 px-5 py-4 text-sm text-amber-900">This server cannot create WebP files. Ask your host for the GD or Imagick extension with WebP support.</Card>}
      <Card className="flex flex-wrap items-center justify-between gap-4 px-5 py-4">
        <div>
          <p className="text-sm font-medium">{s ? `${num(s.webp)} images have WebP copies` : 'Checking your library'}</p>
          <p className="mt-0.5 text-[13px] text-muted-foreground">{s && s.webp_source > 0 ? `They are ${Math.round((1 - s.webp_size / s.webp_source) * 100)}% smaller than the files they stand in for.` : 'Convert your existing images in one go.'}</p>
        </div>
        <Button variant="outline" disabled={!jobs?.counts.webp || !sys?.webp} onClick={() => void startJob('webp')}>{jobs?.counts.webp ? `Convert ${num(jobs.counts.webp)} images` : 'All converted'}</Button>
      </Card>
      <WebpSection d={d} />
      <SaveBar draft={d} />
      {Pro ? <Pro /> : <ProNote title="AVIF" text="AVIF files are often smaller still than WebP. Includes bulk conversion and delivery through server rules." />}
    </div>
  );
}
