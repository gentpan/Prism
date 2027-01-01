import {useLayoutEffect,useRef,useState} from 'react'
import {Check,Pencil,Reply,X} from 'lucide-react'
import {GlassTooltip} from './glass/glass-tooltip'
import {GlassButton} from './glass/glass-button'
import {commentGlass} from './optics'
import {LoadingRing,showSubmitProgress} from './loading'
import {toast} from './toast'

function CommentDialog({target,drafts,onClose}){
    const {actions,button,author,reply,edit}=target
    const {id,original}=actions.dataset
    const copy=actions.closest('.comment-body').querySelector('.comment-copy')
    const modal=useRef(null)
    const slot=useRef(null)
    const editor=useRef(null)
    const [editing,setEditing]=useState(!reply)
    const [phase,setPhase]=useState('idle')
    const locked=phase!=='idle'
    const saveLabel=phase==='saving'?'正在保存评论':phase==='saved'?'评论已保存':'保存修改'
    const [error,setError]=useState('')
    const [raw,setRaw]=useState(()=>edit?JSON.parse(original):'')
    const busy=()=>locked || slot.current.querySelector('#comment')?.readOnly
    function dismiss(){
        if(!busy())onClose()
    }

    // Keep the original form, slider and plugin fields attached to their controllers.
    useLayoutEffect(()=>{
        const dialog=modal.current
        let restore
        if(reply){
            const respond=document.getElementById('respond')
            const comment=respond.querySelector('#comment')
            const parent=respond.querySelector('#comment_parent')
            const previous={id:parent.value,text:comment.value,placeholder:comment.placeholder}
            const spacer=document.createElement('div')
            spacer.style.height=respond.offsetHeight+'px'
            respond.replaceWith(spacer)
            slot.current.append(respond)
            parent.value=id
            comment.value=drafts.get(id) || ''
            comment.placeholder='写下你的回复……'
            restore=()=>{
                if(comment.value)drafts.set(id,comment.value)
                else drafts.delete(id)
                parent.value=previous.id
                comment.value=previous.text
                comment.placeholder=previous.placeholder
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
                    {edit && reply && <GlassButton {...commentGlass} className="tool" type="button"
                        aria-label={editing?'切换到回复':'编辑评论'} title={editing?'切换到回复':'编辑评论'}
                        disabled={locked} onClick={()=>{if(!busy())setEditing(!editing)}}>
                        {editing?<Reply/>:<Pencil/>}
                    </GlassButton>}
                    <GlassButton {...commentGlass} className="tool" type="button" aria-label="关闭" disabled={locked} onClick={dismiss}><X/></GlassButton>
                </div>
            </header>
            <div hidden={editing}>
                <blockquote>{copy.textContent.trim()}</blockquote>
                <div ref={slot}/>
            </div>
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

export function initDiscussion(mount){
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
    if(!list || !window.HTMLDialogElement?.prototype.showModal)return
    const root=mount(document.querySelector('.discussion-dialog-root'))
    const drafts=new Map()
    const form=document.querySelector('#respond #commentform')
    const canReply=form?.querySelector('#comment_parent') && form.querySelector('#comment')
    for(const actions of list.querySelectorAll('.comment-actions')){
        const reply=canReply && actions.querySelector('.comment-reply-link')
        const edit=actions.dataset.edit
        if(!reply && !edit)continue
        const author=actions.closest('.comment-body').querySelector('.comment-info strong').textContent.trim()
        actions.classList.add('prism-ui')
        const label=reply?'回复':'编辑'
        function open(event){
            const target={actions,button:event.currentTarget,author,reply,edit}
            root.render(<CommentDialog target={target} drafts={drafts} onClose={()=>root.render(null)}/>)
        }
        mount(actions).render(<GlassTooltip content={label}>
            <GlassButton {...commentGlass} className={reply?'open-reply':'open-edit'} onClick={open}
                aria-label={label+' '+author} aria-haspopup="dialog">
                {reply?<Reply/>:<Pencil/>}
            </GlassButton>
        </GlassTooltip>)
    }
}
