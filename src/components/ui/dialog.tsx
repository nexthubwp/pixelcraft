import * as React from 'react';
import * as D from '@radix-ui/react-dialog';
import { X } from 'lucide-react';
import { cn } from '@/lib/utils';
import { portal } from './portal';
import { Button } from './button';

export const Dialog = D.Root;

export function DialogContent({ title, description, children, footer, wide }: { title: string; description?: React.ReactNode; children?: React.ReactNode; footer?: React.ReactNode; wide?: boolean }) {
  return (
    <D.Portal container={portal()}>
      <D.Overlay className="fixed inset-0 z-[100000] bg-black/50 data-[state=open]:animate-in data-[state=open]:fade-in-0" />
      <D.Content className={cn('fixed left-1/2 top-1/2 z-[100001] flex max-h-[85vh] w-[calc(100vw-2rem)] -translate-x-1/2 -translate-y-1/2 flex-col rounded-lg border bg-background shadow-xl focus:outline-none', wide ? 'max-w-3xl' : 'max-w-md')} {...(description ? {} : { 'aria-describedby': undefined })}>
        <div className="flex items-start justify-between gap-4 p-5 pb-3">
          <div>
            <D.Title className="text-base font-semibold tracking-tight">{title}</D.Title>
            {description && <D.Description className="mt-1 text-[13px] text-muted-foreground">{description}</D.Description>}
          </div>
          <D.Close asChild><Button variant="ghost" size="icon-sm" aria-label="Close" className="-mr-2 -mt-1"><X /></Button></D.Close>
        </div>
        {children && <div className="overflow-y-auto px-5 pb-5">{children}</div>}
        {footer && <div className="flex flex-wrap justify-end gap-2 border-t p-4">{footer}</div>}
      </D.Content>
    </D.Portal>
  );
}

export interface ConfirmProps { open: boolean; onOpenChange: (o: boolean) => void; title: string; description: React.ReactNode; confirm: string; destructive?: boolean; onConfirm: () => unknown }

export function ConfirmDialog({ open, onOpenChange, title, description, confirm, destructive, onConfirm }: ConfirmProps) {
  const [busy, setBusy] = React.useState(false);
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent
        title={title}
        description={description}
        footer={
          <>
            <Button variant="outline" onClick={() => onOpenChange(false)}>Cancel</Button>
            <Button
              variant={destructive ? 'destructive' : 'default'}
              loading={busy}
              onClick={async () => {
                setBusy(true);
                try { await onConfirm(); onOpenChange(false); } finally { setBusy(false); }
              }}
            >
              {confirm}
            </Button>
          </>
        }
      />
    </Dialog>
  );
}
