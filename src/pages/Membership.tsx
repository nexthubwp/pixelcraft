import { Check, Minus } from 'lucide-react';
import { app } from '@/lib/api';
import { useSlot } from '@/lib/registry';
import { Button } from '@/components/ui/button';
import { Card, CardHeader } from '@/components/ui/card';
import { Table, TD, TH, THead, TR } from '@/components/ui/table';

const ROWS: [string, string | boolean, string | boolean][] = [
  ['Lossless and lossy compression', true, true],
  ['Compression profiles, automatic quality', false, true],
  ['Bulk optimization with pause, resume and retry', true, true],
  ['Scheduled optimization and automatic retry', false, true],
  ['WebP conversion and delivery', true, true],
  ['AVIF conversion and delivery', false, true],
  ['Delivery through server rules', false, true],
  ['Lazy loading for images and iframes', true, true],
  ['Lazy loading exclusions', 'Words, logo, featured', 'Also ID, class, selector, above the fold'],
  ['Resizing', 'One maximum size', 'Rules, cropping, sharpening'],
  ['Backup and restore of originals', false, true],
  ['Images from your own CDN', false, true],
  ['Statistics', 'Overview and log', 'Reports, trends, export'],
  ['Support', 'WordPress.org forum', 'Priority support'],
];
const Cell = ({ v }: { v: string | boolean }) => (typeof v === 'string' ? <>{v}</> : v ? <Check className="size-4" aria-label="Included" /> : <Minus className="size-4 text-muted-foreground" aria-label="Not included" />);

export default function Membership() {
  const Pro = useSlot('membership');
  return (
    <div className="max-w-4xl space-y-6">
      {Pro ? <Pro /> : (
        <Card className="flex flex-wrap items-center justify-between gap-4 px-5 py-5">
          <div><h2 className="text-base font-semibold tracking-tight">PixelCraft Pro is part of NextPress Hub</h2><p className="mt-1 max-w-prose text-[13px] text-muted-foreground">There is no separate licence key. An eligible NextPress Hub membership unlocks Pro on your connected websites, and you install it from the Hub.</p></div>
          <Button asChild><a href={app.upgrade} target="_blank" rel="noreferrer">Open NextPress Hub</a></Button>
        </Card>
      )}
      <Card>
        <CardHeader title="Free and Pro compared" className="pb-2" />
        <Table>
          <THead><TR><TH className="w-1/2">Feature</TH><TH>Free</TH><TH>Pro</TH></TR></THead>
          <tbody>{ROWS.map(([f, a, b]) => <TR key={f}><TD>{f}</TD><TD><Cell v={a} /></TD><TD><Cell v={b} /></TD></TR>)}</tbody>
        </Table>
      </Card>
    </div>
  );
}
