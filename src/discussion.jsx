import {useLayoutEffect,useRef,useState} from 'react'
import {createPortal,flushSync} from 'react-dom'
import {sendForm} from './comment-submit'
import {Check,Pencil,Reply,X} from 'lucide-react'
import {GlassTooltip} from './glass/glass-tooltip'
import {GlassButton} from './glass/glass-button'
import {commentGlass} from './optics'
import {LoadingRing,showSubmitProgress} from './loading'
import {toast} from './toast'

// Match prism_comment_age and refresh at the next change, including on cached pages.
const ageUnits=[[31536000,'年'],[2592000,'个月'],[86400,'天'],[3600,'小时'],[60,'分钟'],[1,'秒']]
export function CommentTime({date,dateTime,href}){
    const [age,setAge]=useState(date)
    useLayoutEffect(()=>{
        const stamp=Date.parse(dateTime)
        if(!Number.isFinite(stamp))return
        let timer
        function refresh(){
            const elapsed=Math.max(1,(Date.now()-stamp)/1000)
            const index=ageUnits.findIndex(([unit])=>elapsed>=unit)
            const [unit,label]=ageUnits[index]
            const count=Math.floor(elapsed/unit)
            setAge(count+' '+label+'前')
            const next=Math.min((count+1)*unit,ageUnits[index-1]?.[0]??Infinity)
            timer=setTimeout(refresh,Math.ceil(Math.min(next-elapsed,86400)*1000))
        }
        refresh()
        return ()=>clearTimeout(timer)
    },[dateTime])
    const time=<time dateTime={dateTime}>{age}</time>
    return <GlassTooltip toggleable container={document.body} className="device-hint" content={date}>
        {href ? <a href={href} aria-label={age+'，'+date}>{time}</a>
              : <button type="button" aria-label={age+'，'+date}>{time}</button>}
    </GlassTooltip>
}

export function CommentBadge({type,title,label}){
    return <GlassTooltip toggleable container={document.body} className="device-hint" content={title}>
        <button type="button" aria-label={label}><span className={'comment-badge is-'+type} aria-hidden="true"/></button>
    </GlassTooltip>
}

export function DeviceIcons({devices}){
    return devices.map(([name,icon],i)=>
        <GlassTooltip key={i} toggleable container={document.body} className="device-hint">
            <button type="button" data-device={icon} aria-label={name}/>
        </GlassTooltip>
    )
}

export function CommentRegion({url,region,flag,detail}){
    const [place,setPlace]=useState({region,flag,detail})
    const slot=useRef(null)
    useLayoutEffect(()=>{
        if(!url)return
        const controller=new AbortController()
        async function load(){
            try{
                const response=await fetch(url,{mode:'same-origin',signal:controller.signal})
                if(!response.ok)return
                const data=await response.json()
                if(typeof data.region==='string')setPlace(data)
            }catch{/* Region is optional. */}
        }
        const target=slot.current.closest('.comment-body,.note-reply')
        const observer=new IntersectionObserver(entries=>{
            if(!entries.some(entry=>entry.isIntersecting))return
            observer.disconnect()
            load()
        },{rootMargin:'240px'})
        observer.observe(target)
        return ()=>{observer.disconnect();controller.abort()}
    },[url])
    if(!place.region)return <span ref={slot} className="comment-region"/>
    const label=<>
        <span className="screen-reader-text">IP 属地</span>
        {place.flag && <img src={place.flag} alt="" width="16" height="16" referrerPolicy="no-referrer" loading="lazy"
            onError={event=>event.currentTarget.hidden=true}/>}
        {place.region}
    </>
    if(!place.detail)return <span className="comment-region">{label}</span>
    return <GlassTooltip toggleable container={document.body} className="device-hint" content={place.detail}>
        <button type="button" className="comment-region" aria-label={'IP 属地：'+place.detail}>{label}</button>
    </GlassTooltip>
}

export function locateComment(node){
    if(!node?.isConnected)return
    node.tabIndex=-1
    node.focus({preventScroll:true})
    node.scrollIntoView({block:'center',behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'})
}

function CommentTool({reply=false,author='',onClick}){
    if(reply)return <button type="button" className="open-reply" onClick={onClick}
        aria-label={author?'回复 '+author:'回复'} aria-haspopup="dialog"><Reply aria-hidden="true"/>回复</button>
    return <GlassTooltip content="编辑评论">
        <GlassButton {...commentGlass} type="button" className="open-edit" onClick={onClick}
            aria-label={author?'编辑评论 '+author:'编辑评论'} aria-haspopup="dialog">
            <Pencil/>
        </GlassButton>
    </GlassTooltip>
}

// Only hold the receipt for this newly submitted comment in this page's memory.
export function RecentEdit({id,edit,onSaved}){
    const [active,setActive]=useState(()=>edit.until>Date.now())
    const [target,setTarget]=useState(null)
    const [current,setCurrent]=useState(edit)
    useLayoutEffect(()=>{
        const timer=setTimeout(()=>setActive(false),edit.until-Date.now())
        return ()=>clearTimeout(timer)
    },[edit])
    async function update(content){
        const result=await sendForm(current.url,new URLSearchParams({
            action:'prism_edit_recent_comment',id,content,token:current.token
        }))
        if(result.id!==id)throw Error('未能确认评论修改。')
        setCurrent({...current,token:result.token,raw:result.raw})
        onSaved(result)
    }
    return <>
        {active && <CommentTool onClick={event=>setTarget({button:event.currentTarget,original:current.raw})}/>}
        {target && createPortal(<CommentDialog target={target} update={update} onClose={()=>setTarget(null)}/>,document.body)}
    </>
}

function CommentDialog({target,drafts,onClose,update}){
    const {actions,button,author,reply,edit}=target
    const {id,original}=actions?.dataset || {}
    const copy=actions?.closest('.comment-body').querySelector('.comment-copy')
    const modal=useRef(null)
    const slot=useRef(null)
    const editor=useRef(null)
    const editing=!reply
    const [phase,setPhase]=useState('idle')
    const locked=phase!=='idle'
    const saveLabel=phase==='saving'?'正在保存评论':phase==='saved'?'评论已保存':'保存修改'
    const [error,setError]=useState('')
    const [raw,setRaw]=useState(()=>edit?JSON.parse(original):target.original || '')
    const busy=()=>locked || slot.current.querySelector('#comment')?.readOnly
    function dismiss(){
        if(!busy())onClose()
    }

    // Keep the original form and plugin fields attached to their controllers.
    useLayoutEffect(()=>{
        const dialog=modal.current
        let restore
        if(reply){
            const respond=document.getElementById('respond')
            const comment=respond.querySelector('#comment')
            const parent=respond.querySelector('#comment_parent')
            const previous={id:parent.value,text:comment.value,placeholder:comment.placeholder,description:comment.getAttribute('aria-describedby')}
            const spacer=document.createElement('div')
            spacer.style.height=respond.offsetHeight+'px'
            respond.replaceWith(spacer)
            slot.current.append(respond)
            parent.value=id
            comment.value=drafts.get(id) || ''
            comment.placeholder='写下你的回复……'
            comment.setAttribute('aria-describedby','reply-quote')
            comment.form.dispatchEvent(new CustomEvent('prism:reply',{detail:copy.textContent.trim()}))
            restore=()=>{
                if(comment.value)drafts.set(id,comment.value)
                else drafts.delete(id)
                parent.value=previous.id
                comment.value=previous.text
                comment.placeholder=previous.placeholder
                if(previous.description)comment.setAttribute('aria-describedby',previous.description)
                else comment.removeAttribute('aria-describedby')
                comment.form.dispatchEvent(new CustomEvent('prism:reply'))
                spacer.replaceWith(respond)
            }
        }
        dialog.showModal()
        return ()=>{
            dialog.close()
            restore?.()
            if(button.isConnected)button.focus({preventScroll:true})
        }
    },[target])
    useLayoutEffect(()=>{
        const input=editing?editor.current:slot.current.querySelector('#comment')
        input?.focus({preventScroll:true})
    },[editing])
    useLayoutEffect(()=>{
        if(phase!=='saved')return
        const timer=setTimeout(()=>{
            onClose()
            toast.success('评论已更新')
        },750)
        return ()=>clearTimeout(timer)
    },[phase,onClose])

    async function save(event){
        event.preventDefault()
        if(locked || !raw.trim())return
        setPhase('saving')
        const started=performance.now()
        setError('')
        try{
            if(update){
                await update(raw)
                await showSubmitProgress(started)
                if(modal.current?.open)setPhase('saved')
                return
            }
            const url=new URL(actions.dataset.edit)
            url.searchParams.set('_fields','id,content')
            const response=await fetch(url,{
                method:'POST',credentials:'same-origin',mode:'same-origin',redirect:'error',
                headers:{'Content-Type':'application/json','X-WP-Nonce':actions.closest('.discussion').dataset.nonce},
                body:JSON.stringify({content:raw})
            })
            if(response.status===401 || response.status===403)throw Error('登录已过期或没有编辑权限，请刷新后重试。')
            const result=await response.json()
            if(!response.ok || String(result.id)!==id || typeof result.content?.rendered!=='string'){
                throw Error(result.message || '评论未能保存，请重试。')
            }
            await showSubmitProgress(started)
            if(!actions.isConnected || !modal.current?.open)return
            // Use WordPress's filtered HTML, never the editor value.
            copy.innerHTML=result.content.rendered
            actions.dataset.original=JSON.stringify(result.content.raw ?? raw)
            setPhase('saved')
        }catch(e){
            setError(e instanceof TypeError || e instanceof SyntaxError?'无法确认保存结果，请检查网络后重试。':e.message)
            setPhase('idle')
        }
    }

    return <dialog ref={modal} className="comment-dialog" aria-labelledby="comment-dialog-title"
        onCancel={event=>{event.preventDefault();dismiss()}}
        onClick={event=>{if(event.target===modal.current)dismiss()}}>
        <div className="comment-sheet">
            <header>
                <h2 id="comment-dialog-title">{editing?'编辑评论':'回复 '+author}</h2>
                <div className="prism-ui">
                    <GlassButton {...commentGlass} className="tool" type="button" aria-label="关闭" disabled={locked} onClick={dismiss}><X/></GlassButton>
                </div>
            </header>
            <div ref={slot} hidden={editing}/>
            {editing && <form className="comment-form edit-form" onSubmit={save}>
                <textarea ref={editor} value={raw} onChange={e=>setRaw(e.target.value)} maxLength={65525}
                    aria-label="评论内容" readOnly={locked} required/>
                {error && <p role="alert">{error}</p>}
                <div className="prism-ui">
                    <GlassButton type="submit" material="tinted" className="tool save-comment" tempo="quick"
                        aria-label={saveLabel} title={saveLabel} data-save={phase}
                        disabled={!raw.trim() || locked} aria-busy={phase==='saving'}>
                        {phase==='saving'?<LoadingRing/>:<Check strokeWidth={phase==='saved'?3:2}/>}
                    </GlassButton>
                </div>
            </form>}
        </div>
    </dialog>
}

function ParentPreview({hash,excerpt}){
    // Read the visible comment when the tooltip opens, including any inline edits.
    const parent=document.getElementById(hash.slice(1))
    return <span className="parent-text">{parent?.querySelector(':scope > .comment-body .comment-copy')?.textContent.trim() || excerpt}</span>
}

export function initDiscussion(mount,revealFallback){
    const write=document.querySelector('.discussion-head .discussion-write')
    if(write){
        mount(write.parentElement).render(
            <GlassButton asChild material="tinted" surface="liquid" tint={.9} className="discussion-write"
                icon={<Pencil aria-hidden="true"/>} iconPosition="start">
                <a href={write.getAttribute('href')}>{write.textContent}</a>
            </GlassButton>
        )
    }
    const list=document.querySelector('#comments .discussion')
    if(!list)return
    // Let the tooltip handle the tap before suppressing the permalink jump.
    list.addEventListener('click',event=>{
        if(event.target.closest('.comment-time a') &&
            (event.pointerType==='touch' || (event.detail && matchMedia('(hover:none)').matches)))event.preventDefault()
    })
    const root=mount(document.querySelector('.discussion-dialog-root'))
    const drafts=new Map()
    const form=document.querySelector('#respond #commentform')
    const canReply=form?.querySelector('#comment_parent') && form.querySelector('#comment')
    function enhance(container,receipt){
        for(const link of container.querySelectorAll('.comment-time > a')){
            const {dateTime}=link.querySelector('time')
            mount(link.parentElement).render(<CommentTime date={link.title} dateTime={dateTime} href={link.href}/>)
        }
        for(const badge of container.querySelectorAll('.comment-badge-slot > .comment-badge')){
            const type=badge.classList.contains('is-admin')?'admin':'friend'
            mount(badge.parentElement).render(<CommentBadge type={type} label={badge.getAttribute('aria-label')} title={badge.title}/>)
        }
        for(const slot of container.querySelectorAll('.comment-devices')){
            const devices=[...slot.children].map(button=>[button.getAttribute('aria-label'),button.dataset.device])
            mount(slot).render(<DeviceIcons devices={devices}/>)
        }
        for(const flag of container.querySelectorAll('.comment-region img')){
            if(flag.complete && !flag.naturalWidth)flag.hidden=true
            else flag.onerror=()=>flag.hidden=true
        }
        for(const slot of container.querySelectorAll('[data-comment-region]')){
            const url=slot.dataset.commentRegion
            const detail=slot.querySelector('.comment-region')?.title
            if(!url && !detail)continue
            const region=slot.querySelector('.region-name')?.textContent
            const flag=slot.querySelector('img')?.src
            mount(slot).render(<CommentRegion url={url} region={region} flag={flag} detail={detail}/>)
        }
        for(const link of container.querySelectorAll('.in-reply-to > a')){
            const {href,hash,title,textContent}=link
            mount(link.parentElement).render(
                <GlassTooltip className="parent-preview" container={document.body} content={()=><ParentPreview hash={hash} excerpt={title}/>}>
                    <a href={href} aria-label={textContent}>{textContent}</a>
                </GlassTooltip>
            )
        }
        if(!window.HTMLDialogElement?.prototype.showModal)return
        if(receipt?.edit && !container.querySelector('.comment-actions')){
            const actions=document.createElement('div')
            actions.className='comment-actions'
            container.querySelector('.comment-body').append(actions)
        }
        for(const actions of container.querySelectorAll('.comment-actions')){
            const reply=canReply && actions.querySelector('.comment-reply-link')
            const edit=actions.dataset.edit
            if(!reply && !edit && !receipt?.edit)continue
            const body=actions.closest('.comment-body')
            const author=body.querySelector('.comment-info strong').textContent.trim()
            actions.classList.add('prism-ui')
            function open(event,isReply){
                const target={actions,button:event.currentTarget,author,reply:isReply,edit:!isReply && edit}
                root.render(<CommentDialog target={target} drafts={drafts} onClose={()=>root.render(null)}/>)
            }
            mount(actions).render(<>
                {edit && <CommentTool author={author} onClick={event=>open(event,false)}/>}
                {receipt?.edit && <RecentEdit id={receipt.id} edit={receipt.edit}
                    onSaved={result=>{body.querySelector('.comment-copy').innerHTML=result.rendered}}/>}
                {reply && <CommentTool reply author={author} onClick={event=>open(event,true)}/>}
            </>)
        }
    }
    enhance(list)
    return receipt=>{
        flushSync(()=>root.render(null))
        if(!receipt.html)return
        const template=document.createElement('template')
        template.innerHTML=receipt.html
        const item=template.content.querySelector('#comment-'+receipt.id)
        if(!item){
            toast.error('评论已提交，暂时无法显示。')
            return
        }
        const parent=receipt.parent && list.querySelector('#comment-'+receipt.parent)
        let group=list
        if(parent){
            group=parent.querySelector(':scope > .children')
            if(!group){
                group=document.createElement('ol')
                group.className='children'
                parent.append(group)
            }
        }
        if(group===list && list.dataset.order==='desc')group.prepend(item)
        else group.append(item)
        list.closest('.discussion-card').hidden=false
        document.getElementById('discussion').textContent=receipt.count==='0'?'评论':receipt.count+' 条评论'
        const badge=document.querySelector('[data-comment-count]')
        if(badge)badge.textContent=receipt.count
        const body=item.querySelector('.comment-body')
        const avatar=body.querySelector('.comment-portrait img')
        if(avatar)revealFallback(avatar)
        flushSync(()=>enhance(item,receipt))
        locateComment(body)
    }
}
