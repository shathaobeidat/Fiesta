import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter } from 'react-router-dom'
// Global styles first, so each component's own stylesheet can refine them.
import './styles/tokens.css'
import './styles/base.css'
import './styles/components.css'
// Fiesta design system: isolated (fx- prefix), so existing pages keep their look.
import './styles/fiesta-ds.css'
import './styles/typography.css' // the one typography system: families, sizes, weights, line heights
import { I18nProvider } from './i18n/I18nContext.jsx'
import { SessionProvider } from './context/SessionContext.jsx'
import { ToastProvider } from './components/ds/Toast.jsx'
import App from './App.jsx'

createRoot(document.getElementById('root')).render(
  <StrictMode>
    <BrowserRouter>
      <I18nProvider>
        <SessionProvider>
          <ToastProvider>
            <App />
          </ToastProvider>
        </SessionProvider>
      </I18nProvider>
    </BrowserRouter>
  </StrictMode>,
)
