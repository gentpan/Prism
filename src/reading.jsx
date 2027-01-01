import {useState,useSyncExternalStore} from 'react'
import {X} from 'lucide-react'
import {Popover,PopoverTrigger,PopoverContent,PopoverTitle,PopoverClose} from '@ui-sdk/react/popover'
import {GlassLayer} from './glass/glass-layer'
import {GlassButton} from './glass/glass-button'
import {roundGlass} from './optics'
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
    preferences={...preferences,...change}
    if(preferences.follow)preferences.night=system.matches
    apply()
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

export function ReadingTools(){
    const settings=useSyncExternalStore(subscribe,()=>preferences)
    const [open,setOpen]=useState(false)
    const narrow=useSyncExternalStore(subscribeWidth,()=>mobile.matches)
    return <Popover open={open} onOpenChange={setOpen}>
        <GlassTooltip side="bottom" disabled={open}>
            <PopoverTrigger aria-label="阅读设置" render={<GlassButton className="tool reading-trigger" size="lg" {...roundGlass}/>}>
                <span aria-hidden="true">Aa</span>
            </PopoverTrigger>
        </GlassTooltip>
        <PopoverContent className="reading-panel prism-ui" data-glass-host="" side="bottom" align="end" sideOffset={12} collisionPadding={12}>
            <GlassLayer floating tint={0.94} blur={18} swell={false} pull={false}/>
            <div className="reading-head">
                <PopoverTitle>阅读设置</PopoverTitle>
                <button type="button" className="reading-reset" onClick={()=>update(defaults)}>恢复默认</button>
                <PopoverClose className="reading-close" aria-label="关闭阅读设置"><X size={16}/></PopoverClose>
            </div>
            <div className="reading-font">
                <RangeSlider label="字号" min={14} max={26} step={1} value={settings.size??(narrow?17:18)} onChange={size=>update({size})}/>
            </div>
            <RangeSlider label="行间距" min={1.4} max={2.4} step={0.05} value={settings.spacing} onChange={spacing=>update({spacing})}/>
            <div className="reading-options">
                <Switch label="专注阅读" labelSide="left" checked={settings.focus} onChange={focus=>update({focus})}/>
                <Switch label="跟随系统" labelSide="left" checked={settings.follow} onChange={follow=>update({follow})}/>
            </div>
        </PopoverContent>
    </Popover>
}
