import type { ComponentType } from 'react'
import { createBrowserRouter } from 'react-router'
import { RequireAuth, RequirePermission } from './auth/guards'
import { CrudPage, type CrudConfig } from './components/CrudPage'
import { AppShell } from './layout/AppShell'
import { modules } from './modules'
import { AuditLogPage } from './pages/AuditLog'
import { Callback, SignedOut } from './pages/auth'
import { CuttingListPage } from './pages/CuttingList'
import { CuttingOrderPage } from './pages/CuttingOrder'
import { FloorPage } from './pages/Floor'
import { HourlyReportPage } from './pages/HourlyReport'
import { InspectionsPage } from './pages/Inspections'
import { LineLoadingPage } from './pages/LineLoading'
import { LineSetupPage } from './pages/LineSetup'
import { LineStaffPage } from './pages/LineStaff'
import { LivePage } from './pages/Live'
import { OperatorsPage } from './pages/Operators'
import { PlannerListPage } from './pages/PlannerList'
import { ReportsPage } from './pages/Reports'
import { WallPage } from './pages/Wall'
import { OutsourcedPage } from './pages/Outsourced'
import { StationsPage } from './pages/Stations'
import { PackingListPage } from './pages/PackingList'
import { PackingOrderPage } from './pages/PackingOrder'
import { PackingPrintPage } from './pages/PackingPrint'
import { QualityPage } from './pages/Quality'
import { ProcessTemplatesPage } from './pages/ProcessTemplates'
import { TicketsPage } from './pages/Tickets'
import { Home } from './pages/Home'
import { OrderDetailPage } from './pages/OrderDetail'
import { ShortagesPage } from './pages/Shortages'
import { StyleDetailPage } from './pages/StyleDetail'
import { NotFound } from './pages/errors'
import { QuotationDetailPage } from './pages/QuotationDetail'
import { QuotationPrintPage } from './pages/QuotationPrint'
import { ProfilePage } from './pages/Profile'
import { SettingsPage } from './pages/Settings'
import { settings } from './settingsConfig'

/** Modules that need more than the plain page; everything else renders CrudPage directly. */
const pages: Record<string, ComponentType<{ config: CrudConfig }>> = {}

export const router = createBrowserRouter([
  // Public: the OAuth redirect target and the post-logout page.
  { path: '/auth/callback', element: <Callback /> },
  { path: '/signed-out', element: <SignedOut /> },

  // A print page: signed in, but without the app shell around it.
  {
    path: '/orders/:id/tickets',
    element: (
      <RequireAuth>
        <RequirePermission permission="cutting.view">
          <TicketsPage />
        </RequirePermission>
      </RequireAuth>
    ),
  },

  {
    path: '/packing-lists/:id/print',
    element: (
      <RequireAuth>
        <RequirePermission permission="cartons.view">
          <PackingPrintPage />
        </RequirePermission>
      </RequireAuth>
    ),
  },
  {
    path: '/packing-lists/:id/delivery-note',
    element: (
      <RequireAuth>
        <RequirePermission permission="cartons.view">
          <PackingPrintPage note />
        </RequirePermission>
      </RequireAuth>
    ),
  },

  {
    path: '/quotations/:id/print',
    element: (
      <RequireAuth>
        <RequirePermission permission="quotations.view">
          <QuotationPrintPage />
        </RequirePermission>
      </RequireAuth>
    ),
  },

  // The wall board fills a large screen.
  {
    path: '/wall',
    element: (
      <RequireAuth>
        <RequirePermission permission="analytics.view">
          <WallPage />
        </RequirePermission>
      </RequireAuth>
    ),
  },

  // Everything else needs a session; each page also needs its permission (403 otherwise).
  {
    element: (
      <RequireAuth>
        <AppShell />
      </RequireAuth>
    ),
    children: [
      {
        index: true,
        element: <Home />,
      },
      ...modules.map((config) => {
        const Page = pages[config.key] ?? CrudPage

        return {
          path: config.path.slice(1),
          element: (
            <RequirePermission permission={`${config.key}.view`}>
              <Page key={config.key} config={config} />
            </RequirePermission>
          ),
        }
      }),
      {
        path: settings.path.slice(1),
        element: (
          <RequirePermission permission={`${settings.key}.view`}>
            <SettingsPage config={settings} />
          </RequirePermission>
        ),
      },
      {
        path: 'styles/:id',
        element: (
          <RequirePermission permission="styles.view">
            <StyleDetailPage />
          </RequirePermission>
        ),
      },
      {
        path: 'quotations/:id',
        element: (
          <RequirePermission permission="quotations.view">
            <QuotationDetailPage />
          </RequirePermission>
        ),
      },
      {
        path: 'orders/:id',
        element: (
          <RequirePermission permission="orders.view">
            <OrderDetailPage />
          </RequirePermission>
        ),
      },
      {
        path: 'shortages',
        element: (
          <RequirePermission permission="material_readiness.view">
            <ShortagesPage />
          </RequirePermission>
        ),
      },
      {
        path: 'process-templates',
        element: (
          <RequirePermission permission="process_templates.view">
            <ProcessTemplatesPage />
          </RequirePermission>
        ),
      },
      {
        path: 'line-loading',
        element: (
          <RequirePermission permission="line_loading.view">
            <LineLoadingPage />
          </RequirePermission>
        ),
      },
      {
        path: 'line-setup',
        element: (
          <RequirePermission permission="line_plans.view">
            <LineSetupPage />
          </RequirePermission>
        ),
      },
      {
        path: 'cutting',
        element: (
          <RequirePermission permission="cutting.view">
            <CuttingListPage />
          </RequirePermission>
        ),
      },
      {
        path: 'cutting/:id',
        element: (
          <RequirePermission permission="cutting.view">
            <CuttingOrderPage />
          </RequirePermission>
        ),
      },
      {
        path: 'floor',
        element: (
          <RequirePermission permission="floor_tracking.view">
            <FloorPage />
          </RequirePermission>
        ),
      },
      {
        path: 'hourly',
        element: (
          <RequirePermission permission="floor_tracking.view">
            <HourlyReportPage />
          </RequirePermission>
        ),
      },
      {
        path: 'quality',
        element: (
          <RequirePermission permission="quality.view">
            <QualityPage />
          </RequirePermission>
        ),
      },
      {
        path: 'outsourced',
        element: (
          <RequirePermission permission="outsourced_jobs.view">
            <OutsourcedPage />
          </RequirePermission>
        ),
      },
      {
        path: 'stations',
        element: (
          <RequirePermission permission="stations.view">
            <StationsPage />
          </RequirePermission>
        ),
      },
      {
        path: 'inspections',
        element: (
          <RequirePermission permission="inspections.view">
            <InspectionsPage />
          </RequirePermission>
        ),
      },
      {
        path: 'line-staff',
        element: (
          <RequirePermission permission="line_staff.view">
            <LineStaffPage />
          </RequirePermission>
        ),
      },
      {
        path: 'packing',
        element: (
          <RequirePermission permission="cartons.view">
            <PackingListPage />
          </RequirePermission>
        ),
      },
      {
        path: 'packing/:id',
        element: (
          <RequirePermission permission="cartons.view">
            <PackingOrderPage />
          </RequirePermission>
        ),
      },
      {
        path: 'live',
        element: (
          <RequirePermission permission="analytics.view">
            <LivePage />
          </RequirePermission>
        ),
      },
      {
        path: 'planner-list',
        element: (
          <RequirePermission permission="planner_list.view">
            <PlannerListPage />
          </RequirePermission>
        ),
      },
      {
        path: 'reports',
        element: (
          <RequirePermission permission="reports.view">
            <ReportsPage />
          </RequirePermission>
        ),
      },
      {
        path: 'operators',
        element: (
          <RequirePermission permission="operators.view">
            <OperatorsPage />
          </RequirePermission>
        ),
      },
      {
        path: 'audit-log',
        element: (
          <RequirePermission permission="audit.view">
            <AuditLogPage />
          </RequirePermission>
        ),
      },
      // Own profile: any signed-in user, no permission.
      { path: 'profile', element: <ProfilePage /> },
      { path: '*', element: <NotFound /> },
    ],
  },
])
