import { useState } from 'react'
import { Link, Navigate, useNavigate } from 'react-router-dom'
import { phone } from '../phone.js'
import { homeOf, useStore } from '../store.jsx'
import { useToast } from '../components/Toast.jsx'
import farm from '../assets/login-farm.webp'
import Icon from '../components/Icon.jsx'
import { Logo } from '../components/Logo.jsx'
import { StatusBar } from '../components/Screen.jsx'

function AccountType({ icon, selected, onSelect, small, children }) {
  return (
    <button type="button" role="radio" aria-checked={selected} onClick={onSelect}
      className={`touch relative flex h-45 items-center rounded-14 text-left font-medium ${small ? 'text-[10.6px] leading-13' : 'text-[11px] leading-13'} ${selected
        ? 'bg-linear-to-b from-[#76172e] to-[#69182d] text-[#fff9fb] shadow-[0_2px_5px_rgb(118,19,45,0.2)]'
        : 'bg-[#fcf4f6] text-login-ink shadow-[inset_0_0_0_1.2px_#e9cbd3,0_1px_4px_rgb(118,19,45,0.08)]'}`}>
      <Icon name={icon} size={selected ? 21 : 20.7} box={small ? 46 : selected ? 37.5 : 45} className={`pl-5 ${selected ? '' : 'text-maroon'}`} />
      <span className="whitespace-nowrap">{children}</span>
      {selected && (
        <span className={`absolute ${small ? 'right-12' : 'right-13.5'}`}>
          <Icon name="tick" />
        </span>
      )}
    </button>
  )
}

const LoginField = ({ icon, children, ...props }) => (
  <div className="flex h-42 items-center rounded-14 bg-[#fcf8f9] shadow-[inset_0_0_0_1px_#e8d8dd,0_1px_4px_rgb(118,19,45,0.06)] focus-within:shadow-[inset_0_0_0_1px_var(--color-maroon-soft)]">
    <Icon name={icon} size={19.5} box={49.4} className="text-maroon-soft" />
    <input className="h-full min-w-0 flex-1 bg-transparent text-[13.2px] text-login-ink outline-none placeholder:text-login-muted" {...props} />
    {children}
  </div>
)

export default function Login() {
  const navigate = useNavigate()
  const toast = useToast()
  const { login, me } = useStore()
  const [type, setType] = useState('farmer')
  const [shown, setShown] = useState(false)
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [busy, setBusy] = useState(false)

  const submit = async (e) => {
    e.preventDefault()
    if (!email.trim() || !password) return toast('Enter your email and password')
    setBusy(true)
    try {
      const user = await login(email, password)
      // The server knows the real account type. The buttons are only a guide.
      if (user.role !== type) toast(`Logged in as ${user.type}`)
      navigate(homeOf(user.role), { replace: true })
    } catch (error) {
      toast(error.message)
      setBusy(false)
    }
  }
  if (phone && !phone.server()) return <Navigate to="/connect" replace />
  if (me && !busy) return <Navigate to={homeOf(me.role)} replace />

  return (
    <div className="flex h-dvh flex-col overflow-y-auto bg-[#f6eaed] text-login-ink">
      <div className="relative mx-auto flex min-h-full w-full max-w-480 shrink-0 flex-col overflow-hidden md:my-auto md:min-h-0 md:max-w-430 md:rounded-32 md:bg-[#f6eaed] md:shadow-[0_8px_32px_rgb(72,19,38,0.18)]">
        <img src={farm} alt="" className="absolute top-0 left-0 w-full max-w-none min-w-390" />
        <div className="relative">
          <StatusBar iconScale={1.2} className="[&>div]:pt-4 [&_span:first-child]:text-white" />
        </div>

        <div className="relative flex flex-col items-center pt-44">
          <Logo size={110.5} radius={31} />
          <p className="mt-7.5 text-[37px] leading-45 font-bold tracking-[-0.026em] text-maroon">InCOWgnito</p>
          <p className="mt-3 text-[12.2px] leading-15 italic">Secure. Smart. For a Better Livestock Future.</p>
          <div className="mt-8 flex items-center gap-10 text-login" aria-hidden="true">
            <span className="h-1 w-79 bg-[#a65c6d]" /><Icon name="star" /><span className="h-1 w-79 bg-[#a65c6d]" />
          </div>
        </div>

        <form onSubmit={submit} className="relative mx-14 mt-12 rounded-[46px] max-[375px]:mx-6 max-[375px]:px-13 bg-linear-to-b from-[#fbf5f7] to-[#f8ecef] px-17 pt-18 pb-19 shadow-[0_4px_12px_rgb(118,19,45,0.12)]">
          <div className="px-8">
            <p className="flex items-center gap-8 text-[14px] leading-17 font-bold text-login"><span className="h-16 w-5 rounded-2 bg-login" />Welcome Back</p>
            <h1 className="mt-0.5 text-[34px] leading-41 font-extrabold tracking-[-0.03em]">Log in</h1>
            <p className="max-w-265 text-[12.7px] leading-17 font-medium text-login-muted">Manage your cattle and ownership records in one place.</p>
            <p className="mt-13 flex items-center text-[11.8px] leading-14 font-bold"><Icon name="users" box={17} className="mr-6 text-login" />Account Type</p>
          </div>

          <div role="radiogroup" aria-label="Account type" className="mx-1 mt-7 grid grid-cols-[167fr_149fr] gap-10 max-[345px]:grid-cols-1">
            <AccountType icon="farmer" small selected={type === 'farmer'} onSelect={() => setType('farmer')}>Farmer /<br />Livestock Owner</AccountType>
            <AccountType icon="shield" selected={type === 'official'} onSelect={() => setType('official')}>Market Official</AccountType>
          </div>

          <div className="mx-1 mt-20 flex flex-col gap-11">
            <LoginField icon="mail" type="email" value={email} onChange={(e) => setEmail(e.target.value)} aria-label="Email Address" placeholder="Email Address" autoComplete="username" />
            <LoginField icon="lock" type={shown ? 'text' : 'password'} value={password} onChange={(e) => setPassword(e.target.value)} aria-label="Password" placeholder="Enter your password" autoComplete="current-password">
              <button type="button" aria-label={shown ? 'Hide password' : 'Show password'} onClick={() => setShown(!shown)} className="flex h-full w-50 items-center justify-center text-login-muted">
                <Icon name={shown ? 'eye' : 'eyeOff'} />
              </button>
            </LoginField>
          </div>

          <Link to="/reset-password" className="mt-9 ml-auto block w-fit text-[11.2px] leading-14 font-semibold text-login underline underline-offset-2">Forgot password?</Link>

          <button type="submit" disabled={busy} className="touch disabled:opacity-60 mx-1 mt-17 flex h-40 w-[calc(100%-2px)] items-center justify-center gap-12.5 rounded-14 bg-linear-to-b from-[#73152c] to-[#651727] text-[14px] font-semibold text-[#fff9fb]">
            <Icon name="login" />{busy ? 'Logging in…' : 'Log In'}
          </button>

          <p className="mt-14 flex items-center gap-9 text-[12.4px] leading-15 font-medium whitespace-nowrap text-login-muted before:h-1 before:flex-1 before:bg-[#cfadb8] after:h-1 after:flex-1 after:bg-[#cfadb8]">New to InCOWgnito?</p>
          <Link to="/signup" className="touch mx-auto mt-7.5 flex h-40 w-267 items-center justify-center gap-8 rounded-14 text-[13.8px] font-semibold text-login shadow-[inset_0_0_0_1.3px_var(--color-login)]">
            <Icon name="userPlus" />Sign Up
          </Link>
          {phone && <Link to="/connect" className="touch mx-auto mt-9 block w-fit text-[11.2px] leading-14 font-semibold text-login underline underline-offset-2">Change the office server</Link>}
        </form>
        <div className="min-h-28 flex-1" />
        <Icon name="waveBack" className="pointer-events-none absolute right-0 bottom-0 text-[#7e203c]/93" />
        <Icon name="waveFront" className="pointer-events-none absolute right-0 bottom-0 text-[#651b30]" />
      </div>
    </div>
  )
}
