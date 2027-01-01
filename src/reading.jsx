import {useState,useSyncExternalStore} from 'react'
import {PopoverTrigger} from '@ui-sdk/react/popover'
import {X} from 'lucide-react'
import {GlassPopover,GlassPopoverContent,GlassPopoverTitle,GlassPopoverClose} from './glass/glass-popover'
import {GlassButtonGroupItem} from './glass/glass-button-group'
import {GlassTooltip} from './glass/glass-tooltip'
import {RangeSlider} from './glass/controls/RangeSlider'
import {Switch} from './glass/controls/Switch'

const root=document.documentElement
const system=matchMedia('(prefers-color-scheme: dark)')
const mobile=matchMedia('(max-width:650px)')
function subscribeWidth(notify){
    mobile.addEventListener('change',notify)
    return ()=>mobile.removeEventListener('change',notify)
}
const defaults={size:null,spacing:1.85,focus:false,follow:false}
const listeners=new Set()
const subscribe=fn=>{listeners.add(fn);return ()=>listeners.delete(fn)}

function load(){
    let saved,night=false
    try{
        night=localStorage.getItem('prism-night')==='yes'
        saved=JSON.parse(localStorage.getItem('prism-reading'))
    }catch{}
    const valid=(n,min,max)=>Number.isFinite(n) && n>=min && n<=max
    return {
        size:valid(saved?.size,14,26)?saved.size:defaults.size,
        spacing:valid(saved?.spacing,1.4,2.4)?saved.spacing:defaults.spacing,
        focus:saved?.focus===true,
        follow:saved?.follow===true,
        night:saved?.follow===true?system.matches:night
    }
}

let preferences=load()
function apply(){
    const {size,spacing,focus,night}=preferences
    if(size===null)root.style.removeProperty('--reading-size')
    else root.style.setProperty('--reading-size',size+'px')
    root.style.setProperty('--reading-spacing',spacing)
    root.toggleAttribute('data-reading-focus',focus)
    root.toggleAttribute('data-night',night)
    root.dataset.theme=night?'dark':'light'
}

function update(change){
    // Text reflows above the controls. Keep the same point under the pointer.
    const tools=document.querySelector('.post-tools')
    const top=tools?.getBoundingClientRect().top
    preferences={...preferences,...change}
    if(preferences.follow)preferences.night=system.matches
    apply()
    if(tools && ('size' in change || 'spacing' in change || 'focus' in change)){
        const delta=tools.getBoundingClientRect().top-top
        if(delta)window.scrollBy(0,delta)
    }
    const {night,...reading}=preferences
    try{
        localStorage.setItem('prism-reading',JSON.stringify(reading))
        if(!reading.follow)localStorage.setItem('prism-night',night?'yes':'no')
    }catch{}
    listeners.forEach(fn=>fn())
}
apply()
system.addEventListener('change',()=>{if(preferences.follow)update({})})
export const toggleNight=()=>update({night:!preferences.night,follow:false})
export const useNight=()=>useSyncExternalStore(subscribe,()=>preferences.night)

export function ReadingTrigger(){
    return <GlassTooltip>
        <PopoverTrigger aria-label="阅读设置" render={<GlassButtonGroupItem className="reading-trigger"/>}>
            <span aria-hidden="true">Aa</span>
        </PopoverTrigger>
    </GlassTooltip>
}

export function ReadingTools({children}){
    const settings=useSyncExternalStore(subscribe,()=>preferences)
    const [open,setOpen]=useState(false)
    const narrow=useSyncExternalStore(subscribeWidth,()=>mobile.matches)
    return <GlassPopover tempo="quick" open={open} onOpenChange={setOpen}>
        {children}
        <GlassPopoverContent className="reading-panel prism-ui" over="edge" side="top" sideOffset={12}
            anchor=".post-tools [role=toolbar]" collisionPadding={12}>
            <div className="reading-head">
                <GlassPopoverTitle>阅读设置</GlassPopoverTitle>
                <button type="button" className="reading-reset" onClick={()=>update(defaults)}>恢复默认</button>
                <GlassPopoverClose className="reading-close" aria-label="关闭阅读设置"><X/></GlassPopoverClose>
            </div>
            <div className="reading-font">
                <RangeSlider label="字号" min={14} max={26} step={1} value={settings.size??(narrow?17:18)} onChange={size=>update({size})}/>
            </div>
            <RangeSlider label="行间距" min={1.4} max={2.4} step={0.05} value={settings.spacing} onChange={spacing=>update({spacing})}/>
            <div className="reading-options">
                <Switch label="专注阅读" labelSide="left" checked={settings.focus} onChange={focus=>update({focus})}/>
                <Switch label="跟随系统" labelSide="left" checked={settings.follow} onChange={follow=>update({follow})}/>
            </div>
        </GlassPopoverContent>
    </GlassPopover>
}
