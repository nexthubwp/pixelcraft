import { app } from '@/lib/api';

/** The brand files are assets/icon.svg and assets/menu-icon.svg: replace them to change the logo everywhere. */
export const LogoIcon = ({ className }: { className?: string }) => <img src={`${app.assets}icon.svg?v=${app.version}`} alt="" className={className} />;
