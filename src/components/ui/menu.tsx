import * as React from 'react';
import * as M from '@radix-ui/react-dropdown-menu';
import { cn } from '@/lib/utils';
import { portal } from './portal';

export const Menu = M.Root;
export const MenuTrigger = M.Trigger;
export const MenuContent = ({ className, children, ...p }: React.ComponentPropsWithoutRef<typeof M.Content>) => (
  <M.Portal container={portal()}>
    <M.Content align="end" sideOffset={6} className={cn('z-[100000] min-w-44 rounded-md border bg-background p-1 shadow-lg', className)} {...p}>{children}</M.Content>
  </M.Portal>
);
export const MenuItem = ({ className, ...p }: React.ComponentPropsWithoutRef<typeof M.Item>) => <M.Item className={cn('flex cursor-pointer items-center gap-2 rounded px-2 py-1.5 text-sm outline-none data-[disabled]:pointer-events-none data-[highlighted]:bg-accent data-[disabled]:opacity-50 [&_svg]:size-4', className)} {...p} />;
export const MenuSeparator = () => <M.Separator className="my-1 h-px bg-border" />;
export const MenuLabel = ({ className, ...p }: React.ComponentPropsWithoutRef<typeof M.Label>) => <M.Label className={cn('px-2 py-1.5 text-xs text-muted-foreground', className)} {...p} />;
