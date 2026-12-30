import { useEffect } from 'react'
import { HashRouter, Navigate, Route, Routes, useLocation } from 'react-router-dom'
import { ToastProvider } from './components/Toast.jsx'
import UpdateNotice from './components/AppUpdate.jsx'
import ReadyNotice from './components/ReadyNotice.jsx'
import { NeedsInternet } from './components/Extra.jsx'
import { useWebsite, websitePage } from './components/Website.jsx'
import { homeOf, StoreProvider, useStore } from './store.jsx'
import Splash from './screens/Splash.jsx'
import Login from './screens/Login.jsx'
import Connect from './screens/Connect.jsx'
import { phone } from './phone.js'
import { ChoosePassword, ResetPassword, SignUp, SignUpDone } from './screens/AccountAccess.jsx'
import FarmerDashboard from './screens/FarmerDashboard.jsx'
import OfficialDashboard from './screens/OfficialDashboard.jsx'
import { CowCamera, Details, Document, Photos, Receipt, ReviewCapture, Submitted } from './screens/Register.jsx'
import { Certificate, CowRecord, Form53, Health, MyCows, PrintOnce } from './screens/Cows.jsx'
import { ReadingCertificate, ReviewCertificate, ScanCertificate } from './screens/Scanner.jsx'
import { EnterReference, VerificationResult, VerifyOwnership } from './screens/Verify.jsx'
import { Chats, Conversation } from './screens/Chats.jsx'
import { Listing, Marketplace, SavedListings, SellCow } from './screens/Market.jsx'
import { Account, ChangePassword, EditProfile } from './screens/Account.jsx'
import { NewTransfer, OwnershipHistory, TransferDetail, Transfers } from './screens/Transfers.jsx'
import { ReviewDetail, Reviews } from './screens/Reviews.jsx'
import { CowOwner, OwnerDetail, Owners } from './screens/Owners.jsx'
import { History, Messages, Notices } from './screens/Notices.jsx'
import { ClaimCow, Registry, Reports, Users, WhoseCow } from './screens/Registry.jsx'
import Trends from './screens/Trends.jsx'
import Rejected from './screens/Rejected.jsx'
import { CowMap } from './screens/CowMap.jsx'
import AppUpdate from './screens/AppUpdate.jsx'

const FARMER = ['farmer'], OFFICIAL = ['official'], ALL = ['farmer', 'official']
const OFFLINE = true // the screen also works without internet

const publicRoutes = { ...(phone && { '/connect': Connect, '/update': AppUpdate }), '/': Splash, '/login': Login, '/signup': SignUp, '/signup/done': SignUpDone, '/reset-password': ResetPassword, '/choose-password': ChoosePassword, '/print/:id': PrintOnce }

/** address: [screen, who may open it, works offline] */
const routes = {
  '/home': [FarmerDashboard, FARMER, OFFLINE],
  '/official': [OfficialDashboard, OFFICIAL, OFFLINE],
  '/register/owner': [CowOwner, OFFICIAL, OFFLINE],
  '/register/photos': [Photos, ALL, OFFLINE],
  '/register/camera': [CowCamera, ALL, OFFLINE],
  '/register/review': [ReviewCapture, ALL, OFFLINE],
  '/register/document': [Document, ALL, OFFLINE],
  '/register/details': [Details, ALL, OFFLINE],
  '/register/submitted/:id': [Submitted, ALL, OFFLINE],
  '/receipt/:id': [Receipt, ALL, OFFLINE],
  '/cows': [MyCows, FARMER, OFFLINE],
  '/cows/:id': [CowRecord, ALL, OFFLINE],
  '/cows/:id/certificate': [Certificate, ALL, OFFLINE],
  '/cows/:id/health': [Health, ALL],
  '/cows/:id/form53': [Form53, ALL],
  '/scan': [ScanCertificate, ALL, OFFLINE],
  '/scan/reading': [ReadingCertificate, ALL, OFFLINE],
  '/scan/review': [ReviewCertificate, ALL],
  '/verify': [VerifyOwnership, ALL],
  '/verify/reference': [EnterReference, ALL],
  '/verify/result/:id': [VerificationResult, ALL],
  '/market': [Marketplace, FARMER],
  '/market/saved': [SavedListings, FARMER],
  '/market/:id': [Listing, FARMER],
  '/market/:id/message': [Conversation, FARMER],
  '/sell': [SellCow, FARMER],
  '/chats': [Chats, FARMER, OFFLINE],
  '/chats/:chatId': [Conversation, FARMER, OFFLINE],
  '/transfers': [Transfers, ALL],
  '/transfers/new/:cowId?': [NewTransfer, FARMER],
  '/transfers/:id': [TransferDetail, ALL],
  '/account': [Account, ALL, OFFLINE],
  '/account/edit': [EditProfile, ALL],
  '/account/password': [ChangePassword, ALL],
  '/account/history': [OwnershipHistory, FARMER],
  '/notices': [Notices, ALL, OFFLINE],
  '/rejected': [Rejected, ALL, OFFLINE],
  '/history/:cow?': [History, ALL],
  '/messages': [Messages, OFFICIAL],
  '/claim': [ClaimCow, FARMER],
  '/whose-cow': [WhoseCow, ALL],
  '/reviews': [Reviews, OFFICIAL],
  '/reviews/:id': [ReviewDetail, OFFICIAL],
  '/owners': [Owners, OFFICIAL],
  '/owners/:key': [OwnerDetail, OFFICIAL],
  '/registry': [Registry, OFFICIAL],
  '/registry/map': [CowMap, OFFICIAL],
  '/trends': [Trends, OFFICIAL, OFFLINE],
  '/users': [Users, OFFICIAL],
  '/reports': [Reports, OFFICIAL],
}

/** Checks log-in, role and internet before a screen opens. The server must check the role again. */
function Guard({ page: [Page, roles, offline] }) {
  const { me, online } = useStore()
  if (!me) return <Navigate to="/login" replace />
  if (!roles.includes(me.role)) return <Navigate to={homeOf(me.role)} replace />
  return online || offline ? <Page /> : <NeedsInternet />
}

/** On the website, a screen that the website has itself opens there instead */
function Pages({ children }) {
  const { website } = useStore()
  const page = websitePage(useLocation().pathname)
  const leave = useWebsite() && page
  useEffect(() => { if (leave) location.replace(website + leave) }, [leave, website])
  return leave ? null : children
}

export default function App() {
  return (
    <ToastProvider>
      <StoreProvider>
        <HashRouter>
          <Pages><Routes>
            {Object.entries(publicRoutes).map(([path, Page]) => <Route key={path} path={path} element={<Page />} />)}
            {Object.entries(routes).map(([path, page]) => <Route key={path} path={path} element={<Guard page={page} />} />)}
            <Route path="*" element={<Navigate to="/" replace />} />
          </Routes></Pages>
          <UpdateNotice />
          <ReadyNotice />
        </HashRouter>
      </StoreProvider>
    </ToastProvider>
  )
}
