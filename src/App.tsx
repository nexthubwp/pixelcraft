import { Component, useEffect, type ComponentType, type ReactNode } from 'react';
import { Toaster } from 'sonner';
import { CloudCog } from 'lucide-react';
import { TooltipProvider } from '@/components/ui/controls';
import { Card } from '@/components/ui/card';
import { StoreProvider } from '@/hooks/useStore';
import { navigate, useRoute } from '@/hooks/useRoute';
import { useSlot } from '@/lib/registry';
import { AppLayout } from '@/layouts/AppLayout';
import { Empty, ErrorState, ProNote } from '@/components/app/bits';
import Overview from '@/pages/Overview';
import Bulk from '@/pages/Bulk';
import Media from '@/pages/Media';
import Settings from '@/pages/Settings';
import Tools from '@/pages/Tools';
import Membership from '@/pages/Membership';
import { Formats, LazyLoad, Resizing } from '@/pages/Features';

function Cdn() {
  const Pro = useSlot('cdn');
  return Pro ? <Pro /> : (
    <div className="max-w-3xl space-y-6">
      <Card><Empty icon={CloudCog} title="Serve images from your own CDN" text="If you use Bunny, CloudFront, KeyCDN, Fastly or another CDN, Pro rewrites image links to its address. PixelCraft does not include a CDN service." /></Card>
      <ProNote title="CDN" text="Connect a CDN address, test it and choose which images it delivers." />
    </div>
  );
}

function Analytics() {
  const Pro = useSlot('analytics');
  return Pro ? <Pro /> : <ProNote title="Analytics" text="Reports by format, savings over time, the images that saved the most, and CSV export." />;
}

const PAGES: Record<string, [string, ComponentType]> = {
  overview: ['Overview', Overview], bulk: ['Bulk Optimize', Bulk], media: ['Media Library', Media], 'lazy-load': ['Lazy Load', LazyLoad], formats: ['WebP & AVIF', Formats],
  resizing: ['Image Resizing', Resizing], cdn: ['CDN', Cdn], settings: ['Settings', Settings], tools: ['Tools', Tools], membership: ['Membership', Membership], analytics: ['Analytics', Analytics],
};

class Boundary extends Component<{ children: ReactNode }, { error: string }> {
  state = { error: '' };
  static getDerivedStateFromError(e: unknown) { return { error: e instanceof Error ? e.message : String(e) }; }
  render() { return this.state.error ? <Card><ErrorState message={this.state.error} retry={() => window.location.reload()} /></Card> : this.props.children; }
}

function Shell() {
  const { page } = useRoute();
  const entry = PAGES[page];
  useEffect(() => { if (!entry) navigate('overview'); window.scrollTo(0, 0); }, [entry, page]);
  if (!entry) return null;
  const [title, Page] = entry;
  return <AppLayout title={title}><Boundary key={page}><Page /></Boundary></AppLayout>;
}

export default function App() {
  return (
    <TooltipProvider delayDuration={200}>
      <StoreProvider><Shell /></StoreProvider>
      <div id="pixelcraft-portal" />
      <Toaster position="bottom-right" toastOptions={{ style: { fontFamily: 'inherit' } }} />
    </TooltipProvider>
  );
}
