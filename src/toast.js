import {createElement} from 'react'
import {createRoot} from 'react-dom/client'
import {GlassLayer} from './glass/glass-layer'
import {navGlass} from './optics'

// The live Toast from 拟物化/website-recovery/preview.html. Keep the stack across PJAX visits.
const stack=document.createElement('div')
stack.id='live-toasts'
stack.lang='zh-CN'
stack.className='pf-messages toast-theme'
stack.setAttribute('aria-label','消息提示')
document.body.append(stack)

const glyphs={info:'\uf129',success:'\uf00c',warning:'\uf12a',error:'\uf00d'}
const reduced=matchMedia('(prefers-reduced-motion: reduce)')
const compact=matchMedia('(max-width: 920px)')
const lenses=new WeakMap()
function syncLens(el){
    if(!compact.matches){
        lenses.get(el)?.unmount()
        lenses.delete(el)
        el.querySelector('.toast-lens')?.remove()
        return
    }
    const lens=document.createElement('span')
    lens.className='toast-lens'
    lens.dataset.glassHost=''
    lens.setAttribute('aria-hidden','true')
    el.prepend(lens)
    const root=createRoot(lens)
    lenses.set(el,root)
    root.render(createElement(GlassLayer,{...navGlass,floating:true,swell:false,pull:false}))
}
compact.addEventListener('change',()=>[...stack.children].forEach(syncLens))
function removeMessage(el){
    lenses.get(el)?.unmount()
    lenses.delete(el)
    el.remove()
}
const capture=()=>new Map([...stack.children].map(el=>[el,el.getBoundingClientRect().top]))
function move(before){
    if(reduced.matches)return
    for(const el of stack.children){
        if(!before.has(el))continue
        const dy=before.get(el)-el.getBoundingClientRect().top
        if(dy)el.animate([{translate:'0 '+dy+'px'},{translate:'0 0'}],{duration:compact.matches?200:750,easing:'ease'})
    }
}

function show(type,message,{description,duration=5000}={}){
    if(stack.children.length>=5)removeMessage(stack.firstElementChild)
    const text=[message].flat().filter(Boolean).join('\n')
    const before=capture()
    const el=document.createElement('div')
    el.className='message '+type+' pf-message-enter-active pf-message-enter-from'
    el.setAttribute('role',type==='error'?'alert':'status')
    el.tabIndex=0
    const icon=document.createElement('div')
    icon.className='icon'
    icon.setAttribute('aria-hidden','true')
    const glyph=document.createElement('i')
    glyph.className='toast-symbol'
    glyph.textContent=glyphs[type]
    icon.append(glyph)
    const content=document.createElement('div')
    content.className='content'
    content.textContent=text
    if(description){
        const detail=document.createElement('span')
        detail.className='toast-detail'
        detail.textContent='\n'+description
        content.append(detail)
    }
    el.setAttribute('aria-label',content.textContent+' 点击关闭')
    el.append(icon,content)
    stack.append(el)
    syncLens(el)
    move(before)
    requestAnimationFrame(()=>requestAnimationFrame(()=>el.classList.remove('pf-message-enter-from')))
    setTimeout(()=>el.classList.remove('pf-message-enter-active'),1100)

    let closing=false
    function close(){
        if(closing || !el.isConnected)return
        closing=true
        clearTimeout(timer)
        el.classList.remove('pf-message-enter-active','pf-message-enter-from')
        el.classList.add('toast-exiting')
        requestAnimationFrame(()=>el.classList.add('pf-message-leave-to'))
        setTimeout(()=>{
            const positions=capture()
            removeMessage(el)
            move(positions)
        },reduced.matches?0:compact.matches?200:1000)
    }
    const timer=setTimeout(close,duration)
    el.addEventListener('click',close)
    el.addEventListener('keydown',e=>{
        if(['Enter',' ','Escape'].includes(e.key)){
            e.preventDefault()
            close()
        }
    })
    return {close}
}

export const toast=Object.fromEntries(Object.keys(glyphs).map(type=>[type,(message,options)=>show(type,message,options)]))
