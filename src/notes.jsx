import {NoteComposer,Keyword,extractKeywords} from './note-composer'
import {useEffect,useLayoutEffect,useRef,useState} from 'react'
import {Check,Heart,MessageCircle,Send} from 'lucide-react'
import {sendForm} from './comment-submit'
import {CommentBadge,CommentRegion,CommentTime,DeviceIcons,RecentEdit,locateComment} from './discussion'
import {LoadingRing,showSubmitProgress,mountPager} from './loading'
import {GuestInput,savedCommenter,VisitorIdentity,websiteAddress} from './content'
import {toast} from './toast'
import {arrangeNotePhotos} from './note-photos'

function NoteForm({site,id,onPosted}){
    const [form,setForm]=useState(null)
    const [cookies]=useState(()=>JSON.parse(site.commentCookies))
    const [saved,setSaved]=useState(()=>savedCommenter(cookies))
    const [phase,setPhase]=useState('')
    const [website,setWebsite]=useState(()=>websiteAddress(saved?.url || ''))
    useEffect(()=>{
        if(phase!=='success')return
        const timer=setTimeout(()=>setPhase(''),1800)
        return ()=>clearTimeout(timer)
    },[phase])
    async function submit(event){
        event.preventDefault()
        const input=form.elements.comment
        if(phase || input.readOnly)return
        if(!input.value.trim()){
            input.focus()
            toast.error('请先填写评论内容。')
            return
        }
        setPhase('pending')
        const body=new FormData(form)
        if(body.has('url'))body.set('url',websiteAddress(body.get('url')))
        input.readOnly=true
        const started=performance.now()
        try{
            const receipt=await sendForm(site.submit,body)
            await showSubmitProgress(started)
            if(!form.isConnected)return
            input.value=''
            setSaved(savedCommenter(cookies))
            onPosted(receipt)
            const message=receipt.status==='approved'?'已发表':'已提交，等待审核'
            setPhase('success')
            toast.success('评论'+message)
        }catch(e){
            if(!form.isConnected)return
            setPhase('')
            toast.error(e instanceof TypeError?'网络异常，请刷新查看评论。':e.message)
        }finally{input.readOnly=false}
    }
    if(site.login)return <a href={site.login} data-no-pjax>登录后发表评论</a>
    const required=site.required==='1'
    return <form ref={setForm} className="comment-form note-form" onSubmit={submit}>
        <input type="hidden" name="comment_post_ID" value={id}/>
        {site.member!=='1' && <>
            {cookies.field && <input type="hidden" name={cookies.field} value="yes"/>}
            {form && <VisitorIdentity form={form} saved={saved} compact/>}
            {['author','email','url'].map(name=>
                <span key={name} className={'prism-field comment-form-'+name}>
                    <GuestInput name={name} required={required && name!=='url'}
                        {...(name==='url'?{value:website,onValueChange:setWebsite,inputMode:'url',onBlur:()=>setWebsite(websiteAddress(website))}:{defaultValue:saved?.[name] || ''})}/>
                </span>)}
        </>}
        <textarea required name="comment" aria-label="评论内容" placeholder="写下你的想法……" maxLength={65525}/>
        <div className="comment-action">
            <button type="submit" className="compose-primary" data-phase={phase} disabled={!!phase}
                aria-busy={phase==='pending'} aria-label={phase==='success'?'已提交':phase?'提交中':'发表评论'}>
                {phase==='success'?<Check aria-hidden="true" strokeWidth={3}/>:phase?<LoadingRing/>:<><Send aria-hidden="true"/>发表评论</>}
            </button>
        </div>
    </form>
}

// Start each piece at the heart and let it fall after its initial burst.
function LikeBurst(){
    return <span className="like-burst" aria-hidden="true">
        {Array.from({length:14},(_,i)=>{
            const angle=Math.PI*(i+.5)/14
            const radius=i%2?44:33
            return <i key={i} style={{
                '--x':Math.round(Math.cos(angle)*radius)+'px',
                '--y':-Math.round(Math.sin(angle)*radius+6)+'px',
                '--spin':(i%2?-1:1)*(180+i*23)+'deg',
                animationDelay:(i%4)*25+'ms'
            }}/>
        })}
    </span>
}

function NoteActions({site,card,keywords}){
    const {note,nonce}=card
    const [vote,setVote]=useState({liked:card.liked==='1',likes:Number(card.likes)})
    const [saving,setSaving]=useState('idle')
    useEffect(()=>{
        if(saving!=='saved')return
        const timer=setTimeout(()=>setSaving('idle'),950)
        return ()=>clearTimeout(timer)
    },[saving])
    // Mount on first open, then keep unsent text when the card is collapsed.
    const [open,setOpen]=useState(null)
    const [discussion,setDiscussion]=useState({rows:[],count:Number(card.comments)})
    const [pending,setPending]=useState(null)
    const [retryOffset,setRetryOffset]=useState(null)
    const loading=pending!==null
    const opening=open && pending===0
    const request=useRef(0)
    const canComment=card.open==='1'
    const likeLabel=vote.liked?'取消点赞':'点赞'
    const interact=fields=>sendForm(site.ajax,new URLSearchParams({action:'prism_note_interact',note,nonce,...fields}))
    async function toggleLike(){
        if(saving==='saving')return
        setSaving('saving')
        try{
            const liked=!vote.liked
            const next=await interact({liked:liked?'1':'0'})
            if(next.liked!==liked || !Number.isInteger(next.likes))throw Error('无法确认点赞状态，请刷新查看。')
            setVote(next)
            setSaving(liked?'saved':'idle')
        }catch(e){
            setSaving('idle')
            toast.error(e instanceof TypeError?'网络异常，请重试。':e.message)
        }
    }
    const postedId=useRef(null)
    useLayoutEffect(()=>{
        if(!postedId.current)return
        locateComment(document.getElementById('note-comment-'+postedId.current))
        postedId.current=null
    },[discussion])
    function posted({row,status,edit}){
        if(!row)return
        request.current++
        setPending(null)
        setRetryOffset(null)
        const pending=status==='unapproved'
        setDiscussion(prev=>({...prev,count:prev.count+(pending?0:1),rows:[{...row,pending,edit},...prev.rows]}))
        setOpen(true)
        postedId.current=row.id
    }
    async function load(offset){
        const seq=++request.current
        setPending(offset)
        setRetryOffset(null)
        try{
            const next=await interact({offset})
            if(seq!==request.current)return
            const keep=offset?discussion.rows:discussion.rows.filter(row=>row.edit)
            const rows=[...keep,...next.rows.filter(row=>!keep.some(old=>old.id===row.id))]
            setDiscussion({...next,rows})
        }catch{
            if(seq===request.current)setRetryOffset(offset)
        }finally{if(seq===request.current)setPending(null)}
    }
    return <>
        <div className="note-buttons">
            {keywords.length>0 && <div className="note-keywords" role="group" aria-label="关键词">
                {keywords.map(word=><Keyword key={word.text} {...word}/>)}
            </div>}
            <button type="button" className="note-like" aria-pressed={vote.liked} data-save={saving}
                aria-disabled={saving==='saving'} aria-busy={saving==='saving'} onClick={toggleLike}
                title={likeLabel} aria-label={saving==='saving'?'提交中':likeLabel+'，'+vote.likes+' 个赞'}>
                <span className="note-heart" aria-hidden="true">
                    {saving==='saving'?<LoadingRing/>:<Heart fill={vote.liked?'currentColor':'none'}/>}
                    {saving==='saved' && <LikeBurst/>}
                </span>
                {vote.likes>0 && vote.likes}
            </button>
            {(canComment || discussion.count>0) && <button type="button" className="note-comment"
                title={open?'收起评论':'展开评论'} aria-controls={'replies-'+note} aria-expanded={!!open}
                aria-busy={!!opening} aria-label={opening?'正在加载评论，点击收起':(open?'收起评论':'展开评论')+'，'+discussion.count+' 条'} onClick={()=>{
                    if(!open)load(0)
                    setOpen(!open)
                }}>
                {opening?<LoadingRing/>:<MessageCircle aria-hidden="true"/>}{discussion.count>0 && discussion.count}
            </button>}
        </div>
        <section id={'replies-'+note} className="note-replies" aria-label="说说评论" hidden={!open}>
            {(open!==null) && <>
                {canComment && <NoteForm site={site} id={note} onPosted={posted}/>}
                <div className="discussion" aria-live="polite" aria-busy={loading}>
                    {discussion.rows.map(row=><div className="note-reply comment-body" key={row.id} id={'note-comment-'+row.id}>
                        <header className="comment-author">
                            <div className="comment-portrait" aria-hidden="true">
                                {Array.from(row.name)[0]}
                                {row.avatar && <img src={row.avatar} alt="" loading="lazy" onError={e=>e.currentTarget.hidden=true}/>}
                            </div>
                            <div className="comment-info">
                                <strong>
                                    {row.url?<a className="url" href={row.url} rel="ugc nofollow">{row.name}</a>:row.name}
                                    {row.badges?.map(badge=><span className="comment-badge-slot" key={badge.type}><CommentBadge {...badge}/></span>)}
                                </strong>
                                <span className="comment-time"><CommentTime date={row.date} dateTime={row.datetime}/></span>
                            </div>
                            {row.source && (row.source.browser || row.source.system || row.source.region || row.source.lookup) &&
                                <span className="comment-source">
                                    {(row.source.browser || row.source.system) && <span className="comment-devices">
                                        <DeviceIcons devices={[row.source.browser,row.source.system].filter(Boolean)}/>
                                    </span>}
                                    {(row.source.lookup || row.source.region) && <CommentRegion url={row.source.lookup} region={row.source.region} flag={row.source.flag} detail={row.source.detail}/>}
                                </span>}
                        </header>
                        {row.edit && <span className="comment-actions prism-ui"><RecentEdit id={row.id} edit={row.edit} onSaved={({text})=>
                            setDiscussion(prev=>({...prev,rows:prev.rows.map(r=>r.id===row.id?{...r,text}:r)}))}/></span>}
                        <div className="comment-content">
                            {row.pending && <p className="awaiting">你的评论正在等待审核。</p>}
                            <p>{row.text}</p>
                        </div>
                    </div>)}
                    {!opening && (retryOffset!==null || discussion.more) &&
                        <button type="button" className="note-more" disabled={loading} aria-busy={loading}
                            onClick={()=>load(retryOffset ?? discussion.rows.filter(row=>!row.pending).length)}>
                            {loading && <LoadingRing/>}
                            {retryOffset!==null?'评论加载失败，点击重试':'查看更多评论'}
                        </button>}
                </div>
            </>}
        </section>
    </>
}

function mountCard(card,mount){
    const element=card.querySelector('.note-interactions')
    const site=card.closest('.note-stream').dataset
    const keywords=extractKeywords(card.querySelector('.prose'),site.archive)
    arrangeNotePhotos(card)
    mount(element).render(<NoteActions site={site} card={element.dataset} keywords={keywords}/>)
}

export function initNotes(mount){
    const composer=document.querySelector('[data-composer]')
    if(composer)mount(composer).render(<NoteComposer config={JSON.parse(composer.dataset.composer)} send={sendForm}/>)
    for(const card of document.querySelectorAll('.note-stream > .note-entry'))mountCard(card,mount)
    const stream=document.querySelector('.collection-page>.note-stream')
    const pager=stream?.parentElement.querySelector('.note-pager')
    if(!pager)return
    const controller=new AbortController()
    mountPager(mount,pager,controller.signal,'note',doc=>{
        const batch=doc.querySelector('.note-stream')
        if(!batch || batch.dataset.archive!==stream.dataset.archive)throw Error()
        const cards=[...batch.querySelectorAll(':scope > .note-entry')].filter(card=>!document.getElementById(card.id))
        stream.append(...cards)
        for(const card of cards)mountCard(card,mount)
        stream.dispatchEvent(new CustomEvent('prism:notes-added',{bubbles:true,detail:cards}))
        return cards
    })
    return ()=>controller.abort()
}
