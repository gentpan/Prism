import {useLayoutEffect,useRef,useState} from 'react'
import {createPortal} from 'react-dom'
import {ArrowUp,Menu,X} from 'lucide-react'
import {GlassLayer} from './glass/glass-layer'
import {readerGlass} from './optics'

// The sticky row keeps its original layout height. Only the glass and its
// contents change, so switching direction cannot itself cause a scroll.
export function useReaderBar(article,actions){
    const [mode,setMode]=useState('')
    const progress=useRef(null)
    useLayoutEffect(()=>{
        if(!article){setMode('');return}
        const header=actions.closest('.site-header')
        let state='',edge=0,frame,lastValue
        function update(){
            frame=0
            const y=Math.max(0,Math.min(scrollY,document.documentElement.scrollHeight-innerHeight))
            const bottom=article.getBoundingClientRect().bottom+y
            const end=Math.max(1,bottom-innerHeight)
            const value=Math.min(100,Math.floor(100*y/end))
            if(progress.current && value!==lastValue){
                progress.current.textContent=value+'%'
                lastValue=value
            }
            let next=state
            if(y<=10)next=''
            else if(!state && y>=60)next='reading'
            else if(state==='reading'){
                edge=Math.max(edge,y)
                if(edge-y>=20)next='navigation'
            }else if(state==='navigation'){
                edge=Math.min(edge,y)
                if(y-edge>=60)next='reading'
            }
            if(next===state)return
            if(next && header.querySelector('[aria-expanded=true],:focus-visible'))return
            state=next
            edge=y
            setMode(next)
        }
        function schedule(){
            if(!frame)frame=requestAnimationFrame(update)
        }
        setMode('')
        update()
        const observer=new ResizeObserver(schedule)
        observer.observe(article)
        observer.observe(article.closest('#prism-content'))
        window.addEventListener('scroll',schedule,{passive:true})
        window.addEventListener('resize',schedule)
        header.addEventListener('focusout',schedule)
        return ()=>{
            observer.disconnect()
            cancelAnimationFrame(frame)
            window.removeEventListener('scroll',schedule)
            window.removeEventListener('resize',schedule)
            header.removeEventListener('focusout',schedule)
        }
    },[article,actions])
    useLayoutEffect(()=>{
        const header=actions.closest('.site-header')
        if(article && mode)header.dataset.readerBar=mode
        return ()=>{delete header.dataset.readerBar}
    },[article,actions,mode])
    return {mode:article?mode:'',progress}
}

export function ReaderBar({actions,article,progress,expanded,toggle}){
    const bar=actions.parentElement
    const title=article.closest('article')?.querySelector('h1')?.textContent.trim()
    const site=bar.querySelector('.brand').getAttribute('aria-label')?.replace(/^返回首页 · /,'')
    function toTop(){
        window.scrollTo({top:0,behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'})
    }
    return <>
        {createPortal(<>
            <div className="reader-surface t-resize" aria-hidden="true">
                <span data-glass-host=""><GlassLayer {...readerGlass} except=".site-header" floating swell={false} pull={false}/></span>
            </div>
            <span className="reader-name">{site}</span>
            <span className="reader-title" title={title}>{title}</span>
        </>,bar)}
        {createPortal(<>
            <button type="button" className="reader-top" title="回到顶部" aria-label="回到顶部" onClick={toTop}>
                <span ref={progress}/><ArrowUp aria-hidden="true"/>
            </button>
            <button type="button" className="reader-menu" aria-label={expanded?'关闭菜单':'打开菜单'}
                aria-controls="prism-more" aria-expanded={expanded} onClick={toggle}>
                {expanded?<X/>:<Menu/>}
            </button>
        </>,actions)}
    </>
}
