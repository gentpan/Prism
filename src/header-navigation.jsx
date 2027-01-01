import {createPortal} from 'react-dom'
import {useLayoutEffect,useRef,useState} from 'react'
import {Dice5,Ellipsis,Search,X} from 'lucide-react'
import {GlassLayer} from './glass/glass-layer'
import {GlassTabBar} from './glass/glass-tab-bar'
import {GlassButton} from './glass/glass-button'
import {GlassTooltip} from './glass/glass-tooltip'
import {InlineSearch} from './search'
import {navGlass,roundGlass} from './optics'

function RandomIcon(){
    return <span className="random-icon"><Dice5/><span className="random-loader"/></span>
}

export function HeaderNavigation({links,categories,actions,randomLink,search,narrow}){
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
    const trigger=()=>document.querySelector('.primary [aria-controls="prism-more"]')
    function close(){
        setPanel(null)
        trigger()?.focus({preventScroll:true})
    }
    useLayoutEffect(()=>{
        function resize(){setPanel(null);setMobile(narrow.matches)}
        narrow.addEventListener('change',resize)
        return ()=>narrow.removeEventListener('change',resize)
    },[narrow])
    useLayoutEffect(()=>{setPanel(null)},[links])
    useLayoutEffect(()=>{
        if(!panel)return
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
    const more=mobile || links.length>5 || categories.length>0
    const tabs=more?links.slice(0,4):links
    const extra=links.slice(tabs.length)
    if(more)tabs.push({value:'more',label:'更多',icon:panel?<X/>:<Ellipsis/>,
        disclosure:{controls:'prism-more',expanded:!!panel,toggle:()=>setPanel(panel?null:'menu')}})
    const active=tabs.find(t=>t.active)?.value ?? ([...extra,...categories].some(t=>t.active)?'more':undefined)
    return <>
        {tabs.length>0 && <GlassTabBar {...navGlass} tint={whiteBar?1:navGlass.tint} items={tabs} value={active}/>}
        {more && <div id="prism-more" ref={area} hidden={!panel}>
            {panel==='menu' && <div className="more-sheet" data-glass-host="">
                <GlassLayer {...navGlass} floating swell={false} pull={false}/>
                <div className="more-items">
                    {mobile && <>
                        <button type="button" onClick={()=>setPanel('search')}><Search/>搜索</button>
                        <a href={randomLink} rel="nofollow" className="random-link"><RandomIcon/>随机访问</a>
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
            {panel==='search' && <InlineSearch {...search} onClose={close}/>}
        </div>}
        {!mobile && createPortal(<>
            <InlineSearch {...search}/>
            <GlassTooltip side="bottom">
                <GlassButton asChild className="tool random-link" aria-label="随机访问" size="lg" {...roundGlass}>
                    <a href={randomLink} rel="nofollow"><RandomIcon/></a>
                </GlassButton>
            </GlassTooltip>
        </>,actions)}
    </>
}
