import { createContext, useCallback, useContext, useEffect, useState } from 'react'

const ToastContext = createContext(() => {})
export const useToast = () => useContext(ToastContext)

export function ToastProvider({ children }) {
  const [toast, setToast] = useState(null)
  const show = useCallback((text) => setToast({ text }), [])
  useEffect(() => {
    if (!toast) return
    const timer = setTimeout(() => setToast(null), Math.max(3000, toast.text.length * 70)) // long messages stay longer
    return () => clearTimeout(timer)
  }, [toast])
  return (
    <ToastContext.Provider value={show}>
      {children}
      <div role="status" className="pointer-events-none fixed inset-x-22 bottom-96 z-50 flex justify-center">
        {toast && <p className="type-small rounded-13 bg-ink px-16 py-10 font-medium text-white">{toast.text}</p>}
      </div>
    </ToastContext.Provider>
  )
}
