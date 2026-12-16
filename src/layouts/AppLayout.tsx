import { useState, type ReactNode } from 'react';
import { Bell, BookOpen, CloudCog, FileImage, Gauge, ImageDown, Images, Layers, Menu as MenuIcon, PanelLeft, Scaling, Settings2, ShieldCheck, Sparkles, Wrench, type LucideIcon } from 'lucide-react';
import { app } from '@/lib/api';
import { cn } from '@/lib/utils';
import { useStore } from '@/hooks/useStore';
import { navigate, useRoute } from '@/hooks/useRoute';
import { Button } from '@/components/ui/button';
import { ProBadge } from '@/components/ui/badge';
import { Menu, MenuContent, MenuItem, MenuLabel, MenuTrigger } from '@/components/ui/menu';
import { Progress, Tooltip } from '@/components/ui/controls';
import { LogoIcon } from '@/components/app/Logo';

interface Item { id: string; label: string; icon: LucideIcon; pro?: boolean }

export const NAV: Item[] = [
  { id: 'overview', label: 'Overview', icon: Gauge },
  { id: 'bulk', label: 'Bulk Optimize', icon: Layers },
  { id: 'media', label: 'Media Library', icon: Images },
  { id: 'lazy-load', label: 'Lazy Load', icon: ImageDown },
  { id: 'formats', label: 'WebP & AVIF', icon: FileImage },
  { id: 'resizing', label: 'Image Resizing', icon: Scaling },
  { id: 'cdn', label: 'CDN', icon: CloudCog, pro: true },
  { id: 'settings', label: 'Settings', icon: Settings2 },
  { id: 'tools', label: 'Tools', icon: Wrench },
];

const KEY = 'pixelcraft-sidebar';
const stored = () => { try { return localStorage.getItem(KEY) === '1'; } catch { return false; } };

export function AppLayout({ title, children }: { title: string; children: ReactNode }) {
  const [collapsed, setCollapsed] = useState(stored);
  const [mobile, setMobile] = useState(false);
  const toggle = () => {
    setCollapsed(!collapsed);
    try { localStorage.setItem(KEY, collapsed ? '0' : '1'); } catch { /* private mode */ }
  };
  return (
    <div className="flex">
      {mobile && <div className="fixed inset-0 z-[9990] bg-black/50 lg:hidden" onClick={() => setMobile(false)} />}
      <Sidebar collapsed={collapsed && !mobile} mobile={mobile} close={() => setMobile(false)} toggle={toggle} />
      <div className="min-w-0 flex-1">
        <Header title={title} openMenu={() => setMobile(true)} />
        <main className="mx-auto max-w-[1240px] p-4 sm:p-6">{children}</main>
      </div>
    </div>
  );
}

function Sidebar({ collapsed, mobile, close, toggle }: { collapsed: boolean; mobile: boolean; close: () => void; toggle: () => void }) {
  const { page } = useRoute();
  const { pro, jobs } = useStore();
  const running = jobs?.open.find((j) => j.status === 'running' && j.remaining > 0);
  const active = page === 'analytics' ? 'overview' : page;
  return (
    <aside
      className={cn(
        'z-[9991] flex h-[calc(100vh-var(--bar))] shrink-0 flex-col bg-sidebar text-sidebar-foreground transition-[width] duration-200',
        'fixed left-0 top-[var(--bar)] lg:sticky',
        collapsed ? 'w-16' : 'w-60',
        mobile ? 'translate-x-0' : 'max-lg:-translate-x-full',
      )}
    >
      <div className={cn('flex h-14 items-center gap-2.5 border-b border-sidebar-border', collapsed ? 'justify-center' : 'px-4')}>
        <LogoIcon className="size-7 shrink-0" />
        {!collapsed && <span className="text-[15px] font-semibold tracking-tight text-white">PixelCraft</span>}
      </div>
      <nav aria-label="PixelCraft" className="flex-1 space-y-0.5 overflow-y-auto p-2.5">
        {NAV.map((n) => {
          const on = active === n.id;
          const link = (
            <a
              key={n.id}
              href={`#/${n.id}`}
              onClick={close}
              aria-current={on ? 'page' : undefined}
              aria-label={collapsed ? n.label : undefined}
              className={cn('flex h-9 items-center gap-3 rounded-md text-sm transition-colors', collapsed ? 'justify-center' : 'px-2.5', on ? 'bg-sidebar-accent font-medium text-white' : 'hover:bg-sidebar-accent/60 hover:text-white')}
            >
              <n.icon className="size-4 shrink-0" />
              {!collapsed && <span className="flex-1">{n.label}</span>}
              {!collapsed && n.pro && !pro?.access && <ProBadge />}
              {!collapsed && n.id === 'bulk' && running && <span className="tabular text-xs text-white">{Math.floor(running.percent)}%</span>}
            </a>
          );
          return collapsed ? <Tooltip key={n.id} text={n.label} side="right">{link}</Tooltip> : link;
        })}
      </nav>
      {running && !collapsed && <Progress value={running.percent} className="mx-4 mb-3 h-1 w-auto bg-sidebar-accent [&>*]:bg-white" label="Job progress" />}
      <div className="space-y-0.5 border-t border-sidebar-border p-2.5 text-xs">
        <a href="#/membership" onClick={close} aria-label="Membership" className={cn('flex h-9 items-center gap-3 rounded-md hover:bg-sidebar-accent/60 hover:text-white', collapsed ? 'justify-center' : 'px-2.5')}>
          <ShieldCheck className={cn('size-4 shrink-0', pro?.access && 'text-white')} />
          {!collapsed && <span className="flex-1">{pro?.access ? <span className="font-medium text-white">Pro active</span> : pro ? 'Pro locked' : 'Free edition'}</span>}
          {!collapsed && <span>v{app.version}</span>}
        </a>
        <button type="button" onClick={toggle} aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'} className={cn('hidden h-9 w-full items-center gap-3 rounded-md hover:bg-sidebar-accent/60 hover:text-white lg:flex', collapsed ? 'justify-center' : 'px-2.5')}>
          <PanelLeft className="size-4 shrink-0" />{!collapsed && 'Collapse'}
        </button>
      </div>
    </aside>
  );
}

function Header({ title, openMenu }: { title: string; openMenu: () => void }) {
  const { notices, pro } = useStore();
  const { page } = useRoute();
  return (
    <header className="sticky top-[var(--bar)] z-30 flex h-14 items-center justify-between gap-3 border-b bg-background px-4 max-[600px]:top-0 sm:px-6">
      <div className="flex min-w-0 items-center gap-2">
        <Button variant="ghost" size="icon-sm" className="-ml-2 lg:hidden" aria-label="Open menu" onClick={openMenu}><MenuIcon /></Button>
        {page === 'analytics' && <><a href="#/overview" className="text-sm text-muted-foreground hover:text-foreground">Overview</a><span className="text-muted-foreground">/</span></>}
        <h1 className="truncate text-base font-semibold tracking-tight">{title}</h1>
      </div>
      <div className="flex items-center gap-1">
        <Menu>
          <MenuTrigger asChild>
            <Button variant="ghost" size="icon" aria-label={`Notifications (${notices.length})`} className="relative"><Bell />{notices.length > 0 && <span className="absolute right-2 top-2 size-2 rounded-full bg-red-600 ring-2 ring-background" />}</Button>
          </MenuTrigger>
          <MenuContent className="w-80">
            <MenuLabel>Notifications</MenuLabel>
            {notices.length === 0 && <p className="px-2 pb-3 pt-1 text-sm">Nothing needs your attention.</p>}
            {notices.map((n) => (
              <MenuItem key={n.id} className="items-start" onSelect={() => n.link && navigate(n.link)}>
                <span className={cn('mt-1.5 size-2 shrink-0 rounded-full', { info: 'bg-zinc-400', warning: 'bg-amber-500', error: 'bg-red-600' }[n.level])} />
                <span className="text-[13px] leading-snug">{n.text}</span>
              </MenuItem>
            ))}
          </MenuContent>
        </Menu>
        <Tooltip text="Documentation" side="bottom"><Button variant="ghost" size="icon" asChild><a href={app.docs} target="_blank" rel="noreferrer" aria-label="Documentation"><BookOpen /></a></Button></Tooltip>
        {pro?.access
          ? <Button variant="outline" size="sm" className="ml-2" onClick={() => navigate('membership')}><ShieldCheck /><span className="max-sm:sr-only">{pro.membership.plan || 'Pro'}</span></Button>
          : <Button size="sm" className="ml-2" onClick={() => navigate('membership')}><Sparkles /><span className="max-sm:sr-only">{pro ? 'Unlock Pro' : 'Get Pro'}</span></Button>}
      </div>
    </header>
  );
}
