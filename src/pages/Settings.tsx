import { Tabs, TabsContent, TabsList } from '@/components/ui/controls';
import { ProBadge } from '@/components/ui/badge';
import { useSlot } from '@/lib/registry';
import { navigate, useRoute } from '@/hooks/useRoute';
import { useStore } from '@/hooks/useStore';
import { CompressionSection, GeneralSection, LazySection, PerformanceSection, ResizeSection, SaveBar, useSettingsDraft, WebpSection } from '@/components/app/sections';
import { ProNote } from '@/components/app/bits';

export default function Settings() {
  const d = useSettingsDraft();
  const { pro } = useStore();
  const { query } = useRoute();
  const Compression = useSlot('compression');
  const FormatsPro = useSlot('formats');
  const Lazy = useSlot('lazy');
  const Resize = useSlot('resize');
  const Backup = useSlot('backup');
  const badge = !pro?.access && <ProBadge className="text-muted-foreground" />;
  return (
    <Tabs value={query.get('tab') ?? 'general'} onValueChange={(v) => navigate(`settings?tab=${v}`)}>
      <TabsList
        label="Settings"
        items={[{ value: 'general', label: 'General' }, { value: 'compression', label: 'Compression' }, { value: 'formats', label: 'WebP & AVIF' }, { value: 'lazy', label: 'Lazy Load' }, { value: 'resize', label: 'Image Resizing' }, { value: 'backup', label: <>Backup{badge}</> }, { value: 'performance', label: 'Performance' }]}
      />
      <div className="mt-6 max-w-3xl">
        <TabsContent value="general"><GeneralSection d={d} /></TabsContent>
        <TabsContent value="compression" className="space-y-6"><CompressionSection d={d} />{Compression ? <Compression /> : <ProNote title="Compression profiles" text="Ready-made profiles for photos and maximum savings, automatic quality per image, and full control over colour sampling and metadata." />}</TabsContent>
        <TabsContent value="formats" className="space-y-6"><WebpSection d={d} />{FormatsPro ? <FormatsPro /> : <ProNote title="AVIF" text="AVIF files are often smaller still than WebP. Includes bulk conversion and delivery through server rules." />}</TabsContent>
        <TabsContent value="lazy" className="space-y-6"><LazySection d={d} />{Lazy ? <Lazy /> : <ProNote title="Advanced exclusions" text="Exclude images by ID, CSS class or CSS selector, and keep everything above the fold loading right away." />}</TabsContent>
        <TabsContent value="resize" className="space-y-6"><ResizeSection d={d} />{Resize ? <Resize /> : <ProNote title="Resizing rules" text="Set different dimensions by file type, file name or content type, with cropping and sharpening." />}</TabsContent>
        <TabsContent value="backup">{Backup ? <Backup /> : <ProNote title="Backup and restore" text="Keeps the original of every image before it is optimized, and puts it back with one click." />}</TabsContent>
        <TabsContent value="performance"><PerformanceSection d={d} /></TabsContent>
        <SaveBar draft={d} />
      </div>
    </Tabs>
  );
}
