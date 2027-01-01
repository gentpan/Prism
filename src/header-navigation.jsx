import {createPortal} from 'react-dom'
import {useLayoutEffect,useRef,useState} from 'react'
import {Search} from 'lucide-react'
import {MenuIcon,menuTab} from './menu-icon'
import {GlassLayer} from './glass/glass-layer'
import {GlassTabBar} from './glass/glass-tab-bar'
import {GlassButton} from './glass/glass-button'
import {GlassTooltip} from './glass/glass-tooltip'
import {SearchButton,SearchDialog} from './search'
import {ReaderBar,useReaderBar} from './reader-bar'
import {navGlass,roundGlass} from './optics'

export const visibleLinks=6

function RandomIcon(){
    return <span className="random-icon">
        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
            <path d="M7 3H17C20.4 3 21 3.6 21 7V17C21 20.4 20.4 21 17 21H7C3.6 21 3 20.4 3 17V7C3 3.6 3.6 3 7 3Z"/>
            <path d="M12 12h.01M8 8h.01M16 16h.01M16 8h.01M8 16h.01"/>
        </svg>
        <span className="random-loader"/>
    </span>
}

export function HeaderNavigation({links,categories,actions,randomLink,search,narrow,article,mobileTools}){
    const {mode,progress}=useReaderBar(article,actions)
    const reading=mode==='reading'
    const [mobile,setMobile]=useState(narrow.matches)
    const [panel,setPanel]=useState(null)
    const [overContent,setOverContent]=useState(()=>window.scrollY>12)
    useLayoutEffect(()=>{
        const sync=()=>setOverContent(window.scrollY>12)
        window.addEventListener('scroll',sync,{passive:true})
        return ()=>window.removeEventListener('scroll',sync)
    },[])
    const whiteBar=!overContent && !document.documentElement.hasAttribute('data-night')
    const area=useRef(null)
    const trigger=()=>reading?actions.querySelector('.reader-menu'):document.querySelector('.primary [aria-controls="prism-more"]')
    function close(){
        setPanel(null)
        trigger()?.focus({preventScroll:true})
    }
    useLayoutEffect(()=>{
        function resize(){setPanel(null);setMobile(narrow.matches)}
        narrow.addEventListener('change',resize)
        return ()=>narrow.removeEventListener('change',resize)
    },[narrow])
    useLayoutEffect(()=>{setPanel(null)},[links,mode])
    useLayoutEffect(()=>{
        function shortcut(event){
            if(event.defaultPrevented || event.isComposing || event.altKey || event.repeat || document.querySelector('dialog[open]'))return
            const hotkey=(event.metaKey || event.ctrlKey) && event.key.toLowerCase()==='k'
            const slash=event.key==='/' && !event.ctrlKey && !event.metaKey
            if(!(hotkey || slash) || event.target.closest('input,textarea,select,[contenteditable=true],[role=textbox]'))return
            event.preventDefault()
            setPanel('search')
        }
        document.addEventListener('keydown',shortcut)
        return ()=>document.removeEventListener('keydown',shortcut)
    },[])
    useLayoutEffect(()=>{
        if(panel!=='menu')return
        function dismiss(event){
            if(!area.current?.contains(event.target) && !trigger()?.contains(event.target))setPanel(null)
        }
        function escape(event){
            if(event.key==='Escape' && !event.isComposing)close()
        }
        document.addEventListener('pointerdown',dismiss,true)
        document.addEventListener('focusin',dismiss)
        document.addEventListener('keydown',escape)
        return ()=>{
            document.removeEventListener('pointerdown',dismiss,true)
            document.removeEventListener('focusin',dismiss)
            document.removeEventListener('keydown',escape)
        }
    },[panel])
    const more=mobile || links.length>visibleLinks || categories.length>0
    const tabs=links.slice(0,visibleLinks).map(menuTab)
    const extra=reading?links:links.slice(tabs.length)
    if(more)tabs.push({value:'more',label:'更多',icon:<MenuIcon name="more" selected={panel==='menu'}/>,
        disclosure:{controls:'prism-more',expanded:panel==='menu',toggle:()=>setPanel(panel?null:'menu')}})
    const active=tabs.find(t=>t.active)?.value ?? ([...extra,...categories].some(t=>t.active)?'more':undefined)
    return <>
        {article && <ReaderBar {...{article,actions,progress}} expanded={reading && panel==='menu'}
            toggle={()=>setPanel(panel?null:'menu')}/>}
        {tabs.length>0 && <GlassTabBar {...navGlass} tint={whiteBar?1:navGlass.tint} items={tabs} value={active}/>}
        {(more || reading) && <div id="prism-more" ref={area} hidden={panel!=='menu'}>
            {panel==='menu' && <div className="more-sheet" data-glass-host="">
                <GlassLayer {...navGlass} floating swell={false} pull={false}/>
                <div className="more-items">
                    {(mobile || reading) && <>
                        {mobile && <button type="button" aria-haspopup="dialog" onClick={()=>setPanel('search')}><Search/>搜索</button>}
                        <a href={randomLink} rel="nofollow" className="random-link"><RandomIcon/>随机访问</a>
                        {mobile && mobileTools}
                        {extra.length>0 && <hr/>}
                    </>}
                    {extra.map(link=><a key={link.value} href={link.url} target={link.target} rel={link.rel}
                        aria-current={link.active?'page':undefined}>{link.icon}{link.label}</a>)}
                    {categories.length>0 && <div className="more-categories" role="group" aria-label="文章分类">
                        <div className="more-section-title">文章分类</div>
                        {categories.map(link=><a key={link.url} href={link.url}
                            aria-current={link.active?'page':undefined}>{link.label}</a>)}
                    </div>}
                </div>
            </div>}
        </div>}
        {panel==='search' && <SearchDialog {...search} onClose={()=>setPanel(null)}/>}
        {mobile && mode && createPortal(
            <SearchButton open={panel==='search'} onOpen={()=>setPanel('search')}/>,actions)}
        {!mobile && createPortal(<>
            <SearchButton open={panel==='search'} onOpen={()=>setPanel('search')}/>
            <GlassTooltip side="bottom">
                <GlassButton asChild className="tool random-link" aria-label="随机访问" size="lg" {...roundGlass}>
                    <a href={randomLink} rel="nofollow"><RandomIcon/></a>
                </GlassButton>
            </GlassTooltip>
        </>,actions)}
    </>
}
