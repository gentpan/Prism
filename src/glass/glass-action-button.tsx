'use client'

// Prism adaptation of GlassActionButton from Liquid Glass UI (Bilal Abdullah Gürşen, MIT).
// One continuous surface. The widest label sizes the button throughout the request.
// Native forms run the action after validation, including implicit keyboard submits.

import { Button } from '@ui-sdk/react/button'
import { useEffect, useRef, useState, type ComponentProps, type CSSProperties, type MouseEvent, type ReactNode } from 'react'

import { GlassLayer, type GlassMaterial } from './glass-layer'
import { DEFAULT_SURFACE, useGlassSurface, type GlassSurface } from './glass-surface'
export type GlassActionState = 'idle' | 'pending' | 'success'

export type GlassActionButtonProps = {
  /** The idle label; also the button's accessible name. */
  children: ReactNode
  /** Runs on press. Return a promise to stay pending until it settles. */
  onAction: () => unknown
  /** Called when `onAction` throws or rejects; the button returns to idle. */
  onActionError?: (error: unknown) => void
  /** Label while `onAction` runs. Default: the idle label. */
  pendingLabel?: ReactNode
  /** Label after `onAction` succeeds. Default: the idle label. */
  successLabel?: ReactNode
  /** Replaces the idle label after a failure, until the next press: say what went wrong and that a press tries again. Default: the idle label. */
  errorLabel?: ReactNode
  /** Milliseconds after a success before returning to idle. 0 (default) stays in the success state. */
  resetAfter?: number
  /** Change it to return to idle: ignoring any pending result. */
  resetKey?: unknown
  material?: GlassMaterial
  /** Which glass (clear): `hybrid`, the kit's own `liquid` or the milky `frosted` (see glass-surface.tsx). Default: the nearest GlassSurfaceProvider's, else `hybrid` (`liquid` where you tint it yourself). */
  surface?: GlassSurface
  size?: 'sm' | 'md' | 'lg'
  /** Clear glass: how much tint covers the backdrop (0–1). */
  tint?: number
  className?: string
} & Omit<ComponentProps<typeof Button>, 'children' | 'className' | 'onClick' | 'render' | 'pendingAnnouncement'>

const sizes = {
  sm: 'h-8 px-4 text-[13px] [&_svg]:size-3.5',
  md: 'h-10 px-5 text-sm [&_svg]:size-4',
  lg: 'h-12 px-6 text-[15px] [&_svg]:size-[18px]',
}

const fallback: Record<GlassMaterial, string> = {
  // Text follows the glass's own tone once it draws, so it reads on any backdrop.
  clear:
    'border border-black/10 bg-white/60 text-neutral-900 shadow-sm backdrop-blur-md dark:border-white/15 dark:bg-white/10 dark:text-white data-[glass-tone=dark]:text-white data-[glass-tone=light]:text-neutral-900',
  tinted: '',
}

const BEND: CSSProperties = { scale: 'var(--glass-bend, 1)' }

const svg = { viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeLinecap: 'round', strokeLinejoin: 'round', 'aria-hidden': true } as const
export const Spinner = () => (
  <svg {...svg} strokeWidth="2.5" data-glass-spin="">
    <path d="M21 12a9 9 0 1 1-6.22-8.56" />
  </svg>
)
const Check = () => (
  <svg {...svg} strokeWidth="2.5">
    <path data-glass-draw="" d="M4.5 12.75l6 6 9-13.5" />
  </svg>
)

export function GlassActionButton({
  children,
  onAction,
  onActionError,
  pendingLabel,
  successLabel,
  errorLabel,
  resetAfter = 0,
  resetKey,
  material = 'clear',
  surface,
  size = 'md',
  tint,
  className = '',
  type = 'button',
  ...rest
}: GlassActionButtonProps) {
  const s = sizes[size]
  // (A tint of yours is that of `liquid`.)
  const glass = useGlassSurface(surface, tint === undefined && !className.includes('--glass-tint') ? DEFAULT_SURFACE : 'liquid')
  const [state, setState] = useState<GlassActionState>('idle')
  // The last action failed: the idle label gives way to `errorLabel` until the next press.
  const [failed, setFailed] = useState(false)
  // Counts the successes: each one makes the glass swell once (GlassLayer's `pulse`).
  const [landed, setLanded] = useState(0)
  const alive = useRef(true)

  const label = state === 'pending' ? (pendingLabel ?? children) : state === 'success' ? (successLabel ?? children) : failed ? (errorLabel ?? children) : children

  useEffect(() => {
    alive.current = true
    return () => {
      alive.current = false
    }
  }, [])

  useEffect(() => {
    if (state !== 'success' || !resetAfter) return
    const id = setTimeout(() => { submitting.current = false; setState('idle') }, resetAfter)
    return () => clearTimeout(id)
  }, [state, resetAfter])

  // A new `resetKey` returns to idle from wherever the button is. The action that was
  // running is not cancelled, but its result no longer reaches the button.
  const runId = useRef(0)
  const button = useRef<HTMLButtonElement>(null)
  const submitting = useRef(false)
  const release = useRef<() => void>(undefined)
  const lastKey = useRef(resetKey)
  useEffect(() => {
    if (Object.is(lastKey.current, resetKey)) return
    lastKey.current = resetKey
    runId.current++
    release.current?.()
    submitting.current = false
    setState('idle')
    setFailed(false)
  }, [resetKey])

  // Non-submit buttons use the UI SDK's normal asynchronous click path.
  const press = (event: MouseEvent<HTMLElement>) => {
    // (Pending, the Button refuses the press itself; done, it is refused here, a form's submit too.)
    if (state !== 'idle') return event.preventDefault()
    return new Promise<void>((done) => {
      release.current = done
      run()
    })
  }

  const run = () => {
    const id = ++runId.current
    const current = () => alive.current && id === runId.current
    setFailed(false)
    setState('pending')
    // (An action that throws at once fails as one whose promise rejects does.)
    const work = new Promise<unknown>((done) => done(onAction()))
    const land = () => {
      if (!current()) return
      setState('success')
      setLanded((n) => n + 1)
      release.current?.()
    }
    const fail = (error: unknown) => {
      if (current()) {
        submitting.current = false
        setState('idle')
        setFailed(true)
        release.current?.()
      }
      onActionError?.(error)
    }
    void work.then(land, fail)
  }

  // Let the browser validate first, including keyboard submission. Respect
  // earlier handlers that already took ownership of this submit event.
  useEffect(() => {
    const host = button.current
    const form = host?.form
    if (type !== 'submit' || !form) return
    const submit = (event: SubmitEvent) => {
      if (event.defaultPrevented || (event.submitter && event.submitter !== host)) return
      event.preventDefault()
      if (state !== 'idle' || submitting.current) return
      submitting.current = true
      run()
    }
    form.addEventListener('submit', submit)
    return () => form.removeEventListener('submit', submit)
  })

  return (
    <Button
      type={type}
      data-glass-host=""
      // Always the quick tempo: the label and the check come in over 250 ms on a strong ease-out.
      data-glass-tempo="quick"
      data-state={state}
      aria-disabled={state !== 'idle' || undefined}
      // The status at the end says it, in the button's own words.
      pendingAnnouncement=""
      ref={button}
      aria-busy={state === 'pending'}
      onClick={type === 'submit' ? undefined : press}
      className={`inline-flex justify-center shrink-0 cursor-pointer items-center rounded-full font-semibold whitespace-nowrap outline-none select-none focus-visible:ring-2 focus-visible:ring-[#3291FF] focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-40 aria-disabled:cursor-default data-disabled:cursor-not-allowed data-disabled:opacity-40 ${s} ${fallback[material]} ${className}`}
      {...rest}
    >
      <GlassLayer material={material} surface={glass} tint={tint} pulse={landed} pulseHold={1.1} />
      <span aria-hidden className="action-face" style={BEND}>
        <span className="invisible">{children}</span>
        <span key={state} data-glass-in="">
          {state === 'pending' ? <Spinner /> : <>{label}{state === 'success' && <Check />}</>}
        </span>
      </span>
      <span className="sr-only">{children}</span>
      <span role="status" className="sr-only">
        {state === 'pending' ? (pendingLabel ?? '') : state === 'success' ? (successLabel ?? '') : failed ? (errorLabel ?? '') : ''}
      </span>
    </Button>
  )
}

export default GlassActionButton
