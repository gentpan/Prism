import {NoteComposer,Keyword,extractKeywords} from './note-composer'
import {useEffect,useRef,useState} from 'react'
import {Heart,MessageCircle,UserRound,Mail,Globe} from 'lucide-react'
import {GlassInput} from './glass/glass-input'
import {CommentSubmit} from './comment-submit'
import {LoadingRing,showSubmitProgress} from './loading'
import {commentCookies,clearLegacyCommenter,savedCommenter,websiteAddress} from './content'
import {toast} from './toast'
import {arrangeNotePhotos} from './note-photos'

async function send(url,body){
    const response=await fetch(url,{method:'POST',body,mode:'same-origin',redirect:'error',headers:{'X-Prism-Comment':'1'}})
    if(!response.headers.get('content-type')?.includes('application/json')){
        const doc=new DOMParser().parseFromString(await response.text(),'text/html')
        throw new Error(doc.querySelector('.wp-die-message p,.wp-die-message')?.textContent.trim() || '请刷新页面后重试。')
    }
    const {success,data}=await response.json()
    if(!response.ok || !success || !data)throw new Error(typeof data==='string'?data:'操作失败，请重试。')
    return data
}

function NoteForm({site,id,onPosted}){
    const form=useRef(null)
    const [saved]=useState(()=>site.member==='1'?null:savedCommenter())
    const [result,setResult]=useState('')
    const [attempt,reset]=useState(0)
    const [website,setWebsite]=useState(()=>websiteAddress(saved?.url || ''))
    useEffect(()=>{
        if(!result)return
        const timer=setTimeout(()=>{setResult('');reset(n=>n+1)},1800)
        return ()=>clearTimeout(timer)
    },[result])
    async function submit(){
        const el=form.current
        const input=el.elements.comment
        if(!el.reportValidity())throw new Error('')
        if(!input.value.trim()){
            input.focus()
            throw new Error('请先填写评论内容。')
        }
        const body=new FormData(el)
        if(body.has('url'))body.set('url',websiteAddress(body.get('url')))
        input.readOnly=true
        const started=performance.now()
        try{
            const receipt=await send(site.submit,body)
            await showSubmitProgress(started)
            if(body.has('author'))clearLegacyCommenter()
            if(!el.isConnected)return
            input.value=''
            onPosted(receipt.discussion)
            const message=receipt.status==='approved'?'已发表':'已提交，等待审核'
            setResult(message)
            toast.success('评论'+message)
        }finally{input.readOnly=false}
    }
    if(site.login)return <a href={site.login} data-no-pjax>登录后发表评论</a>
    const required=site.required==='1'
    return <form ref={form} className="comment-form note-form" onSubmit={e=>e.preventDefault()}>
        <input type="hidden" name="comment_post_ID" value={id}/>
        {site.member!=='1' && <>
            {[[UserRound,'author','昵称','text','name',60],[Mail,'email','邮箱','email','email',100],[Globe,'url','网址（选填）','text','url',200]].map(([Icon,name,label,type,autoComplete,maxLength])=>{
                const mandatory=required && name!=='url'
                return <span key={name} className={'prism-field comment-form-'+name}>
                    <GlassInput name={name} type={type} aria-label={label} placeholder={label+(mandatory?' *':'')}
                        required={mandatory} maxLength={maxLength} autoComplete={autoComplete}
                        start={<Icon className="field-icon" aria-hidden="true"/>} clearable="inside" clearLabel={'清空'+label}
                        {...(name==='url'?{value:website,onValueChange:setWebsite,inputMode:'url',onBlur:()=>setWebsite(websiteAddress(website))}:{defaultValue:saved?.[name] || ''})}/>
                </span>
            })}
        </>}
        <textarea required name="comment" aria-label="评论内容" placeholder="写下你的想法……" maxLength={65525}/>
        {site.member!=='1' && commentCookies().enabled && <label className="comment-form-cookies-consent">
            <input type="checkbox" name="wp-comment-cookies-consent" value="yes" defaultChecked={!!saved?.consent}/>
            在此浏览器记住昵称、邮箱和网址
        </label>}
        <div className="comment-action">
            <CommentSubmit key={attempt} successLabel={result || '已提交'} onConfirm={submit}
                onConfirmError={e=>{if(e.message)toast.error(e instanceof TypeError?'网络异常，请刷新查看评论。':e.message)}}/>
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
    const interact=fields=>send(site.ajax,new URLSearchParams({action:'prism_note_interact',note,nonce,...fields}))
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
    function posted(next){
        request.current++
        setPending(null)
        setRetryOffset(null)
        setDiscussion(next)
    }
    async function load(offset){
        const seq=++request.current
        setPending(offset)
        setRetryOffset(null)
        try{
            const next=await interact({offset})
            if(seq!==request.current)return
            const rows=offset?[...discussion.rows,...next.rows.filter(row=>!discussion.rows.some(old=>old.id===row.id))]:next.rows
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
                <div aria-live="polite" aria-busy={loading}>
                    {discussion.rows.map(row=><div className="note-reply" key={row.id}>
                        <strong>{row.name}</strong><time>{row.date}</time>
                        <p>{row.text}</p>
                    </div>)}
                    {!opening && (retryOffset!==null || discussion.more) &&
                        <button type="button" className="note-more" disabled={loading} aria-busy={loading}
                            onClick={()=>load(retryOffset ?? discussion.rows.length)}>
                            {loading && <LoadingRing/>}
                            {retryOffset!==null?'评论加载失败，点击重试':'查看更多评论'}
                        </button>}
                </div>
            </>}
        </section>
    </>
}

export function initNotes(mount){
    const composer=document.querySelector('[data-composer]')
    if(composer)mount(composer).render(<NoteComposer config={JSON.parse(composer.dataset.composer)} send={send}/>)
    for(const element of document.querySelectorAll('.note-stream .note-interactions')){
        const card=element.closest('.note-entry')
        const site=element.closest('.note-stream').dataset
        const keywords=extractKeywords(card.querySelector('.prose'),site.archive)
        arrangeNotePhotos(card)
        mount(element).render(<NoteActions site={site} card={element.dataset} keywords={keywords}/>)
    }
}
