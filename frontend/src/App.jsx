import { lazy, Suspense, useEffect, useRef } from 'react'
import { heroMemory } from './components/home/heroMemory.js'
import { Outlet, Route, Routes, useLocation } from 'react-router-dom'
import Header from './components/Header.jsx'
import Footer from './components/Footer.jsx'
import { RequireAuth } from './components/ui.jsx'
import Home from './pages/Home.jsx'
import Services from './pages/Services.jsx'
import ServiceDetails from './pages/ServiceDetails.jsx'
import Packages from './pages/Packages.jsx'
import PackageDetails from './pages/PackageDetails.jsx'
import Bag from './pages/Bag.jsx'
import Checkout from './pages/Checkout.jsx'
import { ForgotPassword, Login, ProviderRegister, Register, ResetPassword } from './pages/Auth.jsx'
import Purchases from './pages/Purchases.jsx'
import PurchaseDetails from './pages/PurchaseDetails.jsx'
import Favorites from './pages/Favorites.jsx'
import Profile from './pages/Profile.jsx'
import NotFound from './pages/NotFound.jsx'

// The AI Planner is loaded only when it is opened (keeps the first page load light).
const Planner = lazy(() => import('./pages/Planner.jsx'))
// Provider workspace (/vendor/*, 2026-12-08): its own shell and pages, loaded only when opened.
const VendorApp = lazy(() => import('./vendor/VendorApp.jsx'))
// Fiesta Admin (React, 2026-12-05): its own layout and login, loaded only when /admin is opened.
const AdminApp = lazy(() => import('./admin/AdminApp.jsx'))

// Design-system style guide: only in development (removed from production builds).
const StyleGuide = import.meta.env.DEV ? lazy(() => import('./pages/StyleGuide.jsx')) : null

function Layout() {
  const { pathname } = useLocation()
  const previous = useRef(pathname)
  useEffect(() => {
    // Leaving the homepage: its hero has been seen for this visit (see heroMemory.js).
    if (previous.current === '/' && pathname !== '/') heroMemory.seen = true
    previous.current = pathname
    // Back on the homepage after seeing the hero: the hero itself opens at its end, so don't jump to the top.
    if (pathname === '/' && heroMemory.seen) return
    // Instant: a new page opens at its top (the site-wide smooth scrolling would otherwise animate all the way up).
    window.scrollTo({ top: 0, behavior: 'instant' })
  }, [pathname])

  return (
    <>
      <a href="#main" className="skip-link">Skip to content</a>
      <Header />
      <main id="main">
        <Outlet />
      </main>
      <Footer />
    </>
  )
}

export default function App() {
  return (
    <Routes>
      <Route path="vendor/*" element={<Suspense fallback={<div style={{ minHeight: '100vh' }} />}><VendorApp /></Suspense>} />
      <Route path="admin/*" element={<Suspense fallback={<div style={{ minHeight: '100vh' }} />}><AdminApp /></Suspense>} />
      <Route element={<Layout />}>
        <Route index element={<Home />} />
        <Route path="services" element={<Services />} />
        <Route path="occasions/:occasion" element={<Services />} />
        <Route path="services/:id" element={<ServiceDetails />} />
        <Route path="packages" element={<Packages />} />
        <Route path="packages/:id" element={<PackageDetails />} />
        <Route path="planner" element={<Suspense fallback={<div style={{ minHeight: '70vh' }} />}><Planner /></Suspense>} />
        <Route path="login" element={<Login />} />
        <Route path="register" element={<Register />} />
        <Route path="register/provider" element={<ProviderRegister />} />
        <Route path="forgot-password" element={<ForgotPassword />} />
        <Route path="reset-password" element={<ResetPassword />} />
        <Route path="bag" element={<RequireAuth><Bag /></RequireAuth>} />
        <Route path="checkout" element={<RequireAuth><Checkout /></RequireAuth>} />
        <Route path="purchases" element={<RequireAuth><Purchases /></RequireAuth>} />
        <Route path="purchases/:id" element={<RequireAuth><PurchaseDetails /></RequireAuth>} />
        <Route path="favorites" element={<RequireAuth><Favorites /></RequireAuth>} />
        <Route path="profile" element={<RequireAuth><Profile /></RequireAuth>} />
        {StyleGuide && <Route path="styleguide" element={<Suspense fallback={null}><StyleGuide /></Suspense>} />}
        <Route path="*" element={<NotFound />} />
      </Route>
    </Routes>
  )
}
