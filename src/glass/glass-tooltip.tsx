'use client'

import { Tooltip, TooltipContent, TooltipTrigger } from '@ui-sdk/react/tooltip'
import { useState, type ReactNode, type ReactElement } from 'react'
import { GlassLayer } from './glass-layer'

// UI SDK positions the popup in the top layer and handles hover, focus, touch and Escape.
// Only allocate a lens while the tooltip is shown.
export function GlassTooltip({ children, anchor, container, content, className = '', side = 'top', disabled = false, pinned = false, toggleable = false }: {
  children: ReactElement<{ 'aria-label'?: string }>
  side?: 'top' | 'bottom' | 'left' | 'right'
  anchor?: HTMLElement
  container?: HTMLElement
  content?: ReactNode | (() => ReactNode)
  className?: string
  disabled?: boolean
  pinned?: boolean
  toggleable?: boolean
}) {
  const [open, setOpen] = useState(false)
  const label = children.props['aria-label']
  if (!label) return children
  return (
    <Tooltip open={open || pinned} disabled={disabled} toggleable={toggleable} delay={420} closeDelay={70} type="label" onOpenChange={setOpen}>
      <TooltipTrigger render={children} />
      <TooltipContent anchor={anchor} container={container} side={side} sideOffset={anchor ? 16 : 9} collisionPadding={10} className={`prism-ui prism-hint ${className}`} data-glass-skip="">
        <span data-glass-host="">
          {(open || pinned) && <GlassLayer tint={0.79} blur={8} swell={false} pull={false} />}
          {typeof content === 'function' ? (open || pinned) && content() : content ?? label}
        </span>
      </TooltipContent>
    </Tooltip>
  )
}
