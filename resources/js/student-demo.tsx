import { createRoot } from 'react-dom/client';
import StudentDemo from './demo/StudentDemo';
const root = document.getElementById('app');
if (!root) throw new Error('Missing demo root');
createRoot(root).render(<StudentDemo />);
