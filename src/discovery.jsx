import {mountPager} from './loading'

const format=n=>n.toLocaleString('zh-CN')
function summary(mount,values){
    const dl=document.createElement('dl')
    document.querySelector('.discovery .archive-intro').append(dl)
    mount(dl).render(Object.entries(values).map(([label,n])=>
        <div key={label}><dt>{label}</dt><dd>{format(n)}</dd></div>))
}

// Accept whole visit counts only. Leave arbitrary author tables intact.
function readVisits(table){
    if(table.tBodies.length!==1 || table.tFoot || table.caption || table.querySelector('table,[colspan],[rowspan]'))return
    const items=[]
    let total=0
    for(const row of table.tBodies[0].rows){
        const [name,cell]=row.cells
        const value=cell?.textContent.trim()
        const label=name?.textContent.trim()
        if(row.cells.length!==2 || !label || !/^(?:\d+|\d{1,3}(?:,\d{3})+)$/.test(value))return
        const count=Number(value.replaceAll(',',''))
        total+=count
        if(!Number.isSafeInteger(total))return
        items.push({label,count})
    }
    return {items,total}
}

const palette=['var(--blue-fill)','var(--ink)','#717178','#b4b4bb','#45454b','#939399']
function share(count,total){
    const percent=100*count/total
    if(count && percent<.1)return '<0.1%'
    if(count<total && percent>99.9)return '>99.9%'
    return percent.toFixed(1)+'%'
}
function Breakdown({items,total}){
    const sorted=[...items].sort((a,b)=>b.count-a.count)
    let start=0
    const stops=sorted.map(({count},i)=>{
        const from=start
        start+=count/total*100
        return palette[i%palette.length]+' '+from+'% '+start+'%'
    })
    return <div className="breakdown">
        <div className="visit-ring" style={{background:'conic-gradient('+stops.join(',')+')'}}>
            <div><strong style={{'--digits':format(total).length}}>{format(total)}</strong>次访问</div>
        </div>
        <ol className="visit-ranking">
            {sorted.map(({label,count},i)=><li key={i} style={{'--series':palette[i%palette.length]}}>
                <span>{label}</span><b>{format(count)}</b><small>{share(count,total)}</small>
                <div aria-hidden="true"><i style={{width:(100*count/total)+'%'}}/></div>
            </li>)}
        </ol>
    </div>
}

function Trend({items}){
    const peak=items.reduce((n,item)=>Math.max(n,item.count),0)
    const points=items.map(({count},i)=>[i*800/(items.length-1),150-count/peak*140].join(',')).join(' ')
    return <div className="visit-trend">
        <span>峰值 {format(peak)} 次</span>
        <svg viewBox="0 0 800 150" preserveAspectRatio="none" aria-hidden="true">
            <polygon points={'0,150 '+points+' 800,150'} fill="var(--ink)" opacity=".06"/>
            <polyline points={points} stroke="currentColor" vectorEffect="non-scaling-stroke" strokeWidth="3" fill="none"/>
        </svg>
        <span>{items[0].label}</span><span>{items.at(-1).label}</span>
    </div>
}

function visitors(body,mount){
    let first=true
    for(const table of body.querySelectorAll('table')){
        const data=readVisits(table)
        if(!data)continue
        const block=table.closest('figure.wp-block-table') || table
        const prev=block.previousElementSibling
        const heading=prev?.matches('h2') ? prev : null
        const trend=heading?.textContent.includes('趋势') && data.items.length>1
        const label=trend?'时段':heading?.textContent.includes('地区')?'地区':'来源'
        if(!data.items.length)continue
        if(first){
            summary(mount,{'访问次数':data.total,[label]:data.items.length})
            first=false
        }
        const panel=document.createElement('section')
        panel.className='showcase-panel visit-panel'
        block.before(panel)
        const title=heading || document.createElement('h2')
        if(!heading)title.textContent='访问来源'
        if(trend)title.classList.add('trend-title')
        const chart=document.createElement('div')
        const details=document.createElement('details')
        const toggle=document.createElement('summary')
        toggle.textContent='查看原始数据'
        panel.append(title,chart,details)
        details.append(toggle,block)
        mount(chart).render(!data.total ? <p>暂无访问记录。</p> :
            trend ? <Trend {...data}/> : <Breakdown {...data}/>)
    }
}

export function watchSubscriptions(mount){
    const page=document.querySelector('.subscription-page')
    const stream=page?.querySelector('[data-subscriptions]')
    if(!stream)return
    const controller=new AbortController()
    const {signal}=controller
    const list=stream.querySelector('.subscription-cards')
    const pager=stream.querySelector('.note-pager')
    if(!list || !pager)return
    const link=card=>card.querySelector('h2 a').href
    let pending=false,pages=1
    const updateNext=mountPager(mount,pager,signal,'feed',doc=>{
        const batch=doc.querySelector('.subscription-cards')
        if(!batch)throw Error()
        const seen=new Set([...list.children].map(link))
        const cards=[...batch.children].filter(card=>!seen.has(link(card)))
        list.append(...cards)
        pages++
        return cards
    })
    async function update(){
        if(pending || document.hidden || !stream.isConnected || pager.querySelector('[aria-busy]'))return
        pending=true
        try{
            const url=new URL(location.href)
            url.searchParams.set('prism_feed_fragment','1')
            const requestedPages=pages
            if(pages>1)url.searchParams.set('feed_pages',String(pages))
            const response=await fetch(url,{signal,cache:'no-store',mode:'same-origin'})
            if(!response.ok)return
            const doc=new DOMParser().parseFromString(await response.text(),'text/html')
            const fresh=doc.querySelector('.subscription-cards')
            if(!fresh || requestedPages!==pages || signal.aborted || stream.contains(document.activeElement) || pager.querySelector('[aria-busy]'))return
            const stats=page.querySelector('.archive-intro dl'),counts=doc.querySelector('.archive-intro dl')
            if(stats && counts && stats.textContent!==counts.textContent)stats.replaceWith(counts)
            const cards=[...fresh.children]
            updateNext(doc.querySelector('.note-pager a')?.href)
            if(cards.length!==list.children.length || cards.some((card,i)=>
                link(card)!==link(list.children[i]) || card.textContent!==list.children[i].textContent)){
                list.replaceChildren(...cards)
            }
            if(cards.length)stream.querySelector('.showcase-empty')?.remove()
            else if(!stream.querySelector('.showcase-empty') && doc.querySelector('.showcase-empty')){
                pager.before(doc.querySelector('.showcase-empty'))
            }
        }catch{
            // Leave the last readable page intact until the next check.
        }finally{pending=false}
    }
    stream.addEventListener('error',event=>{
        if(event.target.matches('.foot-friend-avatar img'))event.target.remove()
    },{capture:true,signal})
    const timer=setInterval(update,120000)
    document.addEventListener('visibilitychange',update,{signal})
    return ()=>{clearInterval(timer);controller.abort()}
}

function highlightResults(){
    const query=document.querySelector('.results .feed-head input[name=s]')?.defaultValue.trim()
    if(!query || query.length>160)return
    const terms=query.split(/\s+/).map(s=>s.replace(/[.*+?^${}()|[\]\\]/g,'\\$&'))
    const pattern=new RegExp('('+terms.join('|')+')','gi')
    for(const el of document.querySelectorAll('.results .entry-link :is(h2,p)')){
        if(el.childElementCount)continue
        const parts=el.textContent.split(pattern)
        if(parts.length<2)continue
        el.replaceChildren(...parts.map((part,i)=>{
            if(i%2===0)return part
            const mark=document.createElement('mark')
            mark.textContent=part
            return mark
        }))
    }
}

export function enhanceDiscovery(mount){
    const body=document.querySelector('.discovery .collection-body')
    if(body?.matches('.collection-visitors'))visitors(body,mount)
    highlightResults()
}
