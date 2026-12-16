import { createRoot } from 'react-dom/client';
import '@/host';
import App from '@/App';
import './index.css';

const root = document.getElementById('pixelcraft-root');
if (root) createRoot(root).render(<App />);
