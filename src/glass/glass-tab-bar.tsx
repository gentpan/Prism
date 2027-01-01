'use client'

// Prism adaptation of the Liquid Glass UI tab bar (MIT). Each item goes to a WordPress URL.
// Native links own activation. Hover and keyboard focus only move the glass preview.
//
// Press a tab and the selection comes to it and lifts into a lens; drag, and the lens follows,
// longer and thinner the faster it goes. The bar swells under the press, and dragged past either
// end it stretches after the pointer and springs back when let go. The motion is moerat's Liquid
// Glass's, in `glass-tab-bar-motion.ts`, and so is the way the lens bends (`tabLens` in the engine's
// shader); the bar's glass, its light, rim and shadow, is this kit's.
//
// Two glasses: the bar is a GlassLayer, a surface that holds still but for that stretch, and the
// lens a view of its own over it. It bends two pictures, each its own way: the page with the bar as
// it was drawn on that very frame, and the tabs in the selected colour. Both are moved on the engine's frame.
//
// The lens has two glasses, `lens`: `frosted`, lit from above to go with a frosted bar, with a fine
// line and a soft shadow round it, and `liquid`, the kit's own clear glass with its bright rim.
// A bar of `hybrid` or `frosted` lifts the first, a `liquid` one the second, unless you say.
//
import { useEffect, useLayoutEffect, useRef, useState, type CSSProperties, type ReactNode, type RefObject } from 'react'

import { drawAround, drawDom } from './dom-snapshot'
import { getGlassEngine, rgbCss, settled, surfaceColorOf, type GlassView, type Rgb } from './engine'
import { GlassLayer, stretchGlass, type GlassOptics } from './glass-layer'
import { paintOptions } from './glass-lens'
import { DEFAULT_SURFACE, faceOf, useGlassSurface, type GlassSurface } from './glass-surface'
import { TAB_BAR, createTabBarMotion, type TabBarFrame, type TabBarSize } from './glass-tab-bar-motion'

export type GlassTabBarItem<T extends string> = {
  value: T
  label: string
  /** Drawn at 28 px, whatever its own size. */
  icon: ReactNode
  url?: string
  disclosure?: { controls: string; expanded: boolean; toggle: () => void }
  target?: string
  rel?: string
}

export type GlassTabBarLens = 'frosted' | 'liquid'

export type GlassTabBarProps<T extends string> = {
  items: readonly GlassTabBarItem<T>[]
  value?: NoInfer<T>
  /** Which glass: the kit's own `liquid`, the milky `frosted`, or `hybrid`, frosted with a brighter rim whose light follows the pointer (see glass-surface.tsx). Default: the nearest GlassSurfaceProvider's, else `hybrid` (`liquid` where you tint or tune the glass yourself). */
  surface?: GlassSurface
  /** The glass of the lens the selection lifts into: `frosted`, lit from above with a fine line round it, or `liquid`, the kit's own clear glass with a bright rim. Default: `frosted` on a `hybrid` or `frosted` bar, `liquid` on a `liquid` one. */
  lens?: GlassTabBarLens
  /** How much of the glass's own colour covers what is behind the bar (0–1, default 0.6). */
  tint?: number
  /** How much the bar frosts what is behind it, in px like CSS `blur()` (default 0: sharp). */
  blur?: number
  /** Fine-tuning of the bar's glass (see GlassOptics). */
  optics?: GlassOptics
  /** Set it when something moves behind the bar by itself: the glass then reads the page on every frame. */
  live?: boolean
  /** Classes of the bar's place: its position and width. Each tab asks for 86 px, and they share less evenly. */
  className?: string
  style?: CSSProperties
}

/** The kit's own glass, as Button Group wears it. A press lights the bar as it lights a button, only less (FLASH, of the engine's GLOW); the soft white light under it (LIGHT) is the lens's: lit from the bar, half the row would go white. */
const OPTICS: GlassOptics = { pointerLight: false }
/** This much of a button's light under a press: the bar is long, and at the whole of it the row turns grey on a dark page. */
const FLASH = 0.25
/** The lens is shaded as Tabs' lens is when it is open (GlassLens): this share of the shader's first lens. */
const SHADE = (80 * 1.35) / 120

/** The pill reaches this far past its tab at each side, and the row this far in from the bar's ends (px). */
const PILL_OVER = 4
const ROW_IN = 8
/** The bar's canvas keeps room for this much stretch. */
const STRETCH = 0.18
/** The page is pictured this far round the lens's canvas (px): what a pulled bar comes over. */
const ROOM = 40
/** The lens's canvas past the bar: at its sides, above it, and below it for its shadow (px). */
const PAD = { x: 32, top: 20, bottom: 44 }
/** From here on the lens covers what is under it, and the tabs read as unchosen around it. */
const COVERS = 0.25
/** Runs the lens and the bar's stretch on the host (the tab list). */
function useTabBar(hostRef: RefObject<HTMLDivElement | null>, pillRef: RefObject<HTMLSpanElement | null>, canvasRef: RefObject<HTMLCanvasElement | null>, index: number, count: number, live: boolean, lensGlass: GlassTabBarLens) {
  const selectRef = useRef<((i: number) => void) | null>(null)
  const liveRef = useRef(live)
  liveRef.current = live

  useEffect(() => {
    const host = hostRef.current
    const pill = pillRef.current
    const canvas = canvasRef.current
    const ctx = canvas?.getContext('2d')
    const engine = getGlassEngine()
    if (!host || !pill || !canvas || !ctx || !engine) return
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)')

    const tabs = () => [...host.querySelectorAll<HTMLElement>('a[href],button')]
    const chosen = () => tabs().findIndex((el) => el.hasAttribute('data-preview'))
    const measure = (): TabBarSize => ({
      w: host.offsetWidth,
      h: host.offsetHeight,
      slots: tabs().map((el) => ({ x: el.offsetLeft + el.offsetWidth / 2, w: el.offsetWidth + 2 * PILL_OVER, off: el.matches(':disabled, [aria-disabled="true"]') })),
    })
    let size = measure()
    const motion = createTabBarMotion(size, Math.max(0, chosen()))
    let now: TabBarFrame | null = null
    let stopDriving: (() => void) | null = null
    let lost = false

    // What the lens shows: the page behind the bar and the tabs, each pictured once a press.
    const page = { canvas: document.createElement('canvas'), stale: true }
    /** (`shown`: they have been handed to the engine since they were taken.) */
    const labels = { canvas: document.createElement('canvas'), stale: true, shown: false }
    let surface: Rgb = [1, 1, 1]
    let pillColor = ''
    const dprNow = () => Math.min(window.devicePixelRatio || 1, 2)
    const fit = (c: HTMLCanvasElement, w: number, h: number) => {
      const dpr = dprNow()
      c.width = Math.max(1, Math.round(w * dpr))
      c.height = Math.max(1, Math.round(h * dpr))
      const x = c.getContext('2d')!
      x.setTransform(dpr, 0, 0, dpr, 0, 0)
      return x
    }
    /** Where the bar rests in the window, its pull left out. */
    const restAt = () => {
      const r = host.getBoundingClientRect()
      return { left: r.left + r.width / 2 - (now?.bar.x ?? 0) - size.w / 2, top: r.top + r.height / 2 - (now?.bar.y ?? 0) - size.h / 2 }
    }
    const takePage = () => {
      page.stale = false
      const s = engine.resolveColor(surfaceColorOf(host.parentElement))
      surface = [s[0], s[1], s[2]]
      const x = PAD.x + ROOM
      const y = PAD.bottom + ROOM
      const at = restAt()
      const pc = fit(page.canvas, size.w + 2 * x, size.h + 2 * y)
      pc.fillStyle = rgbCss(surface)
      pc.fillRect(0, 0, size.w + 2 * x, size.h + 2 * y)
      drawDom(pc, document.body, {
        origin: { left: at.left - x, top: at.top - y },
        region: { left: at.left - x, top: at.top - y, right: at.left + size.w + x, bottom: at.top + size.h + y },
        skip: (el) => el === host || el.hasAttribute('data-glass-skip'),
        onStale: () => {
          page.stale = true
          again()
        },
      })
    }
    const takeLabels = () => {
      labels.stale = labels.shown = false
      const st = getComputedStyle(pill)
      const accent = st.color
      pillColor = st.getPropertyValue('--blue-fill').trim() || st.backgroundColor
      const lc = fit(labels.canvas, size.w, size.h)
      // The tabs are read as they are laid out, not as the bar is stretched on this frame.
      const { translate, scale } = host.style
      host.style.translate = host.style.scale = ''
      paintOptions(lc, null, host, accent, () => accent, () => {
        labels.stale = true
        again()
      })
      // Selected SVGs and bitmap icons must use the same ink as the magnified label.
      lc.save()
      lc.globalCompositeOperation = 'source-in'
      lc.fillStyle = accent
      lc.fillRect(0, 0, size.w, size.h)
      lc.restore()
      host.style.translate = translate
      host.style.scale = scale
    }
    const again = () => {
      view.repaint = true
      engine.wake()
    }

    const clearPill = () => {
      for (const name of ['left', 'right', 'top', 'bottom', 'width', 'height', 'opacity']) pill.style.removeProperty(name)
    }
    const stop = () => {
      stopDriving?.()
      stopDriving = null
      now = null
      clearPill()
      host.style.translate = host.style.scale = ''
      delete host.dataset.glassMoving
      delete host.dataset.sliding
      for (const tab of tabs()) tab.removeAttribute('data-on-pill')
      canvas.style.opacity = '0'
      stretchGlass(host, 1, 1, STRETCH)
      view.dirty = true
      engine.wake()
    }
    /** One frame of the motion, before any glass is measured or drawn. */
    const step = (dt: number) => {
      const f = motion.step(dt)
      if (!f.moving) {
        stop()
        return false
      }
      now = f
      const { bar, lens, up } = f
      host.style.translate = `${bar.x.toFixed(3)}px ${bar.y.toFixed(3)}px`
      host.style.scale = `${bar.sx.toFixed(5)} ${bar.sy.toFixed(5)}`
      stretchGlass(host, bar.sx, bar.sy, STRETCH)
      const h = pillHeight(f)
      pill.style.left = `${(lens.x - lens.w / 2).toFixed(2)}px`
      pill.style.right = 'auto'
      pill.style.top = `${((size.h - h) / 2).toFixed(2)}px`
      pill.style.bottom = 'auto'
      pill.style.width = `${lens.w.toFixed(2)}px`
      pill.style.height = `${h.toFixed(2)}px`
      canvas.style.opacity = Math.min(1, up / COVERS).toFixed(3)
      // The preview target changes before the spring arrives. Invert only the label on blue.
      if (!host.hasAttribute('data-sliding')) host.dataset.sliding = ''
      tabs().forEach((tab, i) => {
        tab.toggleAttribute('data-on-pill', !pill.classList.contains('hidden') && Math.abs(size.slots[i].x - lens.x) < lens.w / 2 - PILL_OVER)
      })
      if (up >= COVERS) host.dataset.glassMoving = ''
      else delete host.dataset.glassMoving
      return true
    }
    const pillHeight = (f: TabBarFrame) => (size.h - 2 * PILL_OVER + f.lens.grow) * f.lens.sy
    const run = () => {
      stopDriving ??= engine.drive(step)
      engine.wake()
    }

    const view: GlassView = {
      canvas,
      ctx,
      dirty: false,
      visible: false,
      step: (_, still) => {
        if (still && now) {
          motion.release(false)
          motion.rest(Math.max(0, chosen()))
          stop()
        }
        return !!now
      },
      lens: () => {
        const f = now
        if (!f || f.up < 0.002) return null
        const { bar, lens, up } = f
        const h = pillHeight(f)
        // Shaded as GlassLens is when open: designed for a lens 120 units tall over an option of 80.
        const unit = (size.h - 2 * PILL_OVER) / 80
        const width = size.w + 2 * PAD.x
        const height = size.h + PAD.top + PAD.bottom
        const at = restAt()
        return {
          left: -PAD.x,
          top: -PAD.top,
          width,
          height,
          unit,
          cx: PAD.x + lens.x,
          cy: PAD.top + size.h / 2,
          hx: lens.w / 2,
          hy: h / 2,
          radius: 999,
          bodyX: 0,
          face: lensGlass === 'frosted' ? faceOf(lensGlass, lens.w, h, host.dataset.glassTone === 'dark') : undefined,
          bevel: 62 * SHADE,
          shadow: 0.12,
          shadowSoftness: 34 * SHADE,
          shadowOffset: 22 * SHADE,
          cursorLight: true,
          pointerLight: true,
          strength: Math.max(up, 1e-4),
          color: surface,
          surface,
          edgeClear: 0,
          refraction: {
            paint: (back, front, kept) => {
              if (page.stale || liveRef.current) takePage()
              if (labels.stale) takeLabels()
              back.translate(PAD.x, PAD.top)
              const { w, h: tall } = size
              // The page and the bar's glass are not stretched with the host: undone here, as on the bar's own canvas.
              back.save()
              back.translate(w / 2, tall / 2)
              back.scale(1 / bar.sx, 1 / bar.sy)
              back.translate(-w / 2, -tall / 2)
              back.drawImage(page.canvas, -bar.x - PAD.x - ROOM, -bar.y - PAD.bottom - ROOM, w + 2 * (PAD.x + ROOM), tall + 2 * (PAD.bottom + ROOM))
              const glass = host.querySelector<HTMLCanvasElement>(':scope > canvas')
              if (glass && glass !== canvas && glass.width > 1) back.drawImage(settled(glass), parseFloat(glass.style.left), parseFloat(glass.style.top), parseFloat(glass.style.width), parseFloat(glass.style.height))
              back.restore()
              // Keep the blue backing as the lens lifts. Let the rim and spring show the press.
              back.fillStyle = pillColor
              back.beginPath()
              back.roundRect(lens.x - lens.w / 2, (tall - h) / 2, lens.w, h, Math.min(lens.w, h) / 2)
              back.fill()
              // The labels are bent by themselves: the lens magnifies them, and not the bar. They
              // stay where they are while it moves: painted once a press, and not once a frame.
              if (kept && labels.shown) return 'back'
              labels.shown = true
              front.translate(PAD.x, PAD.top)
              front.drawImage(labels.canvas, 0, 0, w, tall)
            },
            refract: 0,
            magnify: 0,
            dispersion: 0,
            tab: { lift: Math.max(up, 1e-4), size: f.size, zoom: 1 + TAB_BAR.magnify * f.size, dark: host.dataset.glassTone === 'dark' },
            blurCenter: 0,
            blurEdge: 0,
            frost: 0,
          },
          // What the lens's rim mirrors: the page around the bar.
          reflection: {
            height: size.h,
            paint: (around, reach) => {
              drawAround(around, document.body, { left: at.left - PAD.x, top: at.top - PAD.top, width, height }, reach, {
                skip: (el) => el === canvas || el.hasAttribute('data-glass-skip'),
                onStale: again,
              })
            },
          },
          screenX: at.left + bar.x + size.w / 2 + (lens.x - size.w / 2) * bar.sx,
          screenY: at.top + bar.y + size.h / 2,
        }
      },
      lost: () => {
        lost = true
        motion.release(false)
        stop()
      },
    }

    selectRef.current = (i) => {
      if (i < 0 || motion.held || i === motion.selected) return
      if (lost || reduced.matches || !view.visible) {
        motion.rest(i)
        if (now) stop()
        return
      }
      if (!now) {
        // Still until now: the bar may have changed size since it last moved.
        size = measure()
        motion.layout(size)
        motion.rest(motion.selected)
      }
      labels.stale = true
      motion.select(i)
      // Hold the previous position until the first spring frame.
      step(0)
      run()
    }

    // Press, drag, release. The pointer is not captured: the bar listens on the window for the one that holds it.
    let finger = -1
    let rest = { left: 0, top: 0 }
    const local = (e: PointerEvent) => ({ x: e.clientX - rest.left, y: e.clientY - rest.top })
    const onMove = (e: PointerEvent) => {
      if (e.pointerId !== finger) return
      motion.move(local(e))
      run()
    }
    const letGo = () => {
      finger = -1
      removeEventListener('pointermove', onMove)
      removeEventListener('pointerup', onUp)
      removeEventListener('pointercancel', onUp)
      removeEventListener('blur', onUp)
    }
    const onUp = (e: PointerEvent | FocusEvent) => {
      if ('pointerId' in e && e.pointerId !== finger) return
      letGo()
      // Reconcile with hover/focus, including a release outside the bar.
      motion.release(false)
      selectRef.current?.(chosen())
      run()
    }
    const onDown = (e: PointerEvent) => {
      if (e.button !== 0 || finger !== -1 || lost || reduced.matches || !view.visible) return
      if (!now) {
        size = measure()
        motion.layout(size)
        motion.rest(Math.max(0, chosen()))
      }
      rest = restAt()
      page.stale = labels.stale = true
      if (!motion.press(local(e))) return
      finger = e.pointerId
      addEventListener('pointermove', onMove)
      addEventListener('pointerup', onUp)
      addEventListener('pointercancel', onUp)
      addEventListener('blur', onUp)
      run()
    }
    const onDragStart = (e: DragEvent) => {
      if (finger !== -1) e.preventDefault()
    }
    const onScroll = () => {
      if (!now) return
      page.stale = true
      again()
    }
    host.addEventListener('pointerdown', onDown)
    host.addEventListener('dragstart', onDragStart)
    addEventListener('scroll', onScroll, { passive: true, capture: true })
    const io = new IntersectionObserver((entries) => {
      // One call can carry several changes, oldest first: the last one is where the glass is now.
      view.visible = entries[entries.length - 1].isIntersecting
    })
    io.observe(host)
    const ro = new ResizeObserver(() => {
      if (host.offsetWidth === size.w && host.offsetHeight === size.h) return
      size = measure()
      motion.layout(size)
      page.stale = labels.stale = true
      if (!now) motion.rest(motion.selected)
    })
    ro.observe(host)
    engine.add(view)
    // (At rest the lens is not drawn, and says so itself: a press on another tab may come at any time.)
    engine.prepare(['tab', 'lit'])
    stretchGlass(host, 1, 1, STRETCH)

    return () => {
      letGo()
      stop()
      engine.remove(view)
      io.disconnect()
      ro.disconnect()
      host.removeEventListener('pointerdown', onDown)
      host.removeEventListener('dragstart', onDragStart)
      removeEventListener('scroll', onScroll, { capture: true })
      selectRef.current = null
    }
  }, [hostRef, pillRef, canvasRef, count, lensGlass])

  useLayoutEffect(() => {
    selectRef.current?.(index)
  }, [index])
}

export function GlassTabBar<T extends string>({ items, value, surface, lens, tint, blur, optics, live = false, className = '', style }: GlassTabBarProps<T>) {
  const [hover, setHover] = useState<number | null>(null)
  const [focus, setFocus] = useState<number | null>(null)
  const host = useRef<HTMLDivElement>(null)
  const pill = useRef<HTMLSpanElement>(null)
  const canvas = useRef<HTMLCanvasElement>(null)
  const glass = useGlassSurface(surface, tint === undefined && blur === undefined && !optics ? DEFAULT_SURFACE : 'liquid') // (A tint, a frost or optics of yours are those of `liquid`.)
  const current = items.findIndex((item) => item.value === value)
  const expanded = items.findIndex(item => item.disclosure?.expanded)
  const index = expanded >= 0 ? expanded : hover ?? focus ?? current
  useTabBar(host, pill, canvas, index, items.length, live, lens ?? (glass === 'liquid' ? 'liquid' : 'frosted'))
  const column = `(100% - ${2 * ROW_IN}px) / ${items.length}`
  return (
    <div className={`max-w-full ${className}`} style={{ width: `calc(${items.length * 86 + 2 * ROW_IN}px * var(--nav-scale, 1))`, ...style }}>
      <div
        ref={host}
        data-glass-nav=""
        onPointerLeave={() => setHover(null)}
        onPointerCancel={() => setHover(null)}
        onKeyDown={event => {
          const links = host.current!.querySelectorAll<HTMLElement>('a[href],button')
          const from = Array.from(links).indexOf(event.target as HTMLElement)
          const targets: Record<string, number> = {
            ArrowLeft: (from + items.length - 1) % items.length,
            ArrowRight: (from + 1) % items.length,
            Home: 0,
            End: items.length - 1,
          }
          const to = targets[event.key]
          if (to === undefined || event.metaKey || event.altKey || event.ctrlKey) return
          event.preventDefault()
          setHover(null)
          links[to].focus()
        }}
        data-glass-host=""
        className="relative isolate flex h-[62px] w-full touch-pan-y rounded-full bg-white/70 text-neutral-900 ring-1 ring-black/10 backdrop-blur-md ring-inset select-none [-webkit-tap-highlight-color:transparent] dark:bg-neutral-900/70 dark:text-white dark:ring-white/15 data-[glass-tone=dark]:text-white data-[glass-tone=light]:text-neutral-900"
        style={{ padding: `4px ${ROW_IN}px` }}
      >
        {/* The glass layer must be the host's first child. */}
        <GlassLayer surface={glass} floating tint={tint} blur={blur} live={live} swell={false} flash={FLASH} slack={{ x: 40, y: 40, fixedWidth: true }} optics={optics ? { ...OPTICS, ...optics } : OPTICS} />
        {/* The resting selection. Its width is a variable, so that the motion can write `width` and take it away again. While it moves its place is written by the motion, and the lifted lens keeps its tint. */}
        <span
          ref={pill}
          aria-hidden
          data-glass-highlight=""
          data-glass-host=""
          className={`pointer-events-none absolute inset-y-1 w-[var(--tab-bar-pill)] rounded-full bg-black/[0.075] text-[color:var(--tab-bar-accent,#0055b3)] ${glass !== 'liquid' ? 'dark:bg-black/[0.34]' : 'dark:bg-white/[0.12]'} dark:text-[color:var(--tab-bar-accent,#7ac0ff)] ${index < 0 ? 'hidden' : ''}`}
          style={{ insetInlineStart: `calc(${ROW_IN - PILL_OVER}px + ${Math.max(0, index)} * ${column})`, ['--tab-bar-pill' as string]: `calc(${column} + ${2 * PILL_OVER}px)` }}
        >
          <GlassLayer surface="liquid" material="tinted" tint={.9} swell={false} pull={false} />
        </span>
        {items.map((item, i) => {
          const Tab = item.disclosure ? 'button' : 'a'
          return <Tab
            key={item.value}
            type={item.disclosure ? 'button' : undefined}
            aria-controls={item.disclosure?.controls}
            aria-expanded={item.disclosure?.expanded}
            href={item.url}
            target={item.target}
            rel={item.rel}
            aria-current={i === current ? 'page' : undefined}
            data-preview={i === index ? '' : undefined}
            onPointerEnter={event => { if (event.pointerType === 'mouse') setHover(i) }}
            onFocus={event => {
              if (event.currentTarget.matches(':focus-visible')) {
                setHover(null)
                setFocus(i)
              }
            }}
            onBlur={() => setFocus(null)}
            onClick={event => {
              if (item.disclosure) return item.disclosure.toggle()
              if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || item.target) return
              if (item.url === location.href && !location.hash) {
                event.preventDefault()
                window.scrollTo({ top: 0, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' })
              }
            }}
            className="relative flex min-w-0 flex-1 cursor-pointer flex-col items-center justify-center gap-px rounded-full px-0.5 pt-px leading-3 font-semibold tracking-[.01em]"
          >
            <span aria-hidden className="grid size-7 shrink-0 place-items-center [&>*]:size-full">
              {item.icon}
            </span>
            <span className="max-w-full truncate">{item.label}</span>
          </Tab>
        })}
        <canvas ref={canvas} aria-hidden style={{ position: 'absolute', zIndex: 30, maxWidth: 'none', pointerEvents: 'none', width: 0, height: 0, opacity: 0 }} />
      </div>
    </div>
  )
}
