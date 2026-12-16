/**
 * What PixelCraft Pro builds on: the same React instance, the same components, the same state. Nothing is bundled twice.
 * PIXELCRAFT_API_VERSION (PHP) is raised when something here changes in a way that breaks Pro.
 */
import * as React from 'react';
import * as jsx from 'react/jsx-runtime';
import { toast } from 'sonner';
import { api, app } from '@/lib/api';
import * as utils from '@/lib/utils';
import { register } from '@/lib/registry';
import { useApi } from '@/hooks/useApi';
import { useDraft } from '@/hooks/useDraft';
import { useStore } from '@/hooks/useStore';
import { navigate, useRoute } from '@/hooks/useRoute';
import * as badge from '@/components/ui/badge';
import * as button from '@/components/ui/button';
import * as card from '@/components/ui/card';
import * as controls from '@/components/ui/controls';
import * as dialog from '@/components/ui/dialog';
import * as menu from '@/components/ui/menu';
import * as table from '@/components/ui/table';
import * as bits from '@/components/app/bits';
import * as charts from '@/components/app/Charts';
import { LinesRow, Section } from '@/components/app/sections';

export const host = {
  React, jsx, register, app, toast, api, navigate, useRoute, useApi, useDraft, useStore,
  ...utils, ...badge, ...button, ...card, ...controls, ...dialog, ...menu, ...table, ...bits, ...charts, LinesRow, Section,
};
export type Host = typeof host;

declare global {
  interface Window { PixelCraftHost: Host }
}
window.PixelCraftHost = host;
