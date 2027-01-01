import {enhanceDiscovery} from './discovery'
import {enhanceShowcase} from './showcase'
import {Field} from '@ui-sdk/react/field'
import {createInputController} from '@ui-sdk/react/input'
import {Folder,UserRound,Mail,Globe,Pencil,X,UserRoundX,IdCard,LogOut,BadgeCheck} from 'lucide-react'
import {useLayoutEffect,useRef,useState} from 'react'
import {createPortal} from 'react-dom'
import {LoadingRing} from './loading'
import {GlassButton} from './glass/glass-button'
import {commentGlass} from './optics'
import {GlassTooltip} from './glass/glass-tooltip'
import {GlassLayer} from './glass/glass-layer'
import {GlassInput,GlassInputError} from './glass/glass-input'
import {GlassBadge} from './glass/glass-badge'

// Remove the pre-Cookie profile once per page load. Never restore it.
try{localStorage.removeItem('prism-commenter')}catch{}

const guestFields={
    author:{label:'昵称',Icon:UserRound,type:'text',autoComplete:'name',maxLength:245},
    email:{label:'邮箱',Icon:Mail,type:'email',autoComplete:'email',maxLength:100},
    url:{label:'网址（选填）',Icon:Globe,type:'text',autoComplete:'url',maxLength:200}
}

export function GuestInput({name,required,...props}){
    const {label,Icon,...defaults}=guestFields[name]
    return <GlassInput name={name} required={required} aria-label={label}
        placeholder={label+(required?' *':'')} clearable="inside" clearLabel={'清空'+label.split('（')[0]}
        start={<Icon className="field-icon" aria-hidden="true" strokeWidth={1.75}/>}
        {...defaults} {...props}/>
}

export function websiteAddress(value){
    const text=value.trim()
    if(!text || /^https?:\/\//i.test(text))return text
    const address=text.replace(/^\/\//,'')
    if(/^[/?#\\]/.test(address))return text
    const candidate='https://'+address
    try{
        const parsed=new URL(candidate)
        if(!parsed.username && !parsed.password &&
            (parsed.hostname.includes('.') || parsed.hostname==='localhost' || parsed.hostname.startsWith('['))){
            return candidate
        }
    }catch{}
    return text
}

function RoleLabel({admin,member}){
    return <span className="identity-role" data-glass-host="">
        <GlassLayer surface="liquid" material={admin?'tinted':'clear'} tint={admin ? .88 : .6}
            blur={12} swell={false} pull={false}/>
        {admin?<span className="comment-badge is-admin" aria-hidden="true"/>:member?<BadgeCheck/>:null}
        {admin?'博主':member?'已登录':'访客'}
    </span>
}

function enhanceAccount(form,mount){
    const account=form.querySelector('.comment-identity')
    if(!account)return
    const role=account.querySelector('.identity-role')
    const holder=document.createElement('span')
    holder.className='identity-badge prism-ui'
    role.replaceWith(holder)
    mount(holder).render(<RoleLabel member admin={account.classList.contains('is-admin')}/>)
    const tools=account.querySelector('.identity-tools')
    tools.classList.add('prism-ui')
    const [profile,logout]=tools.querySelectorAll('a')
    mount(tools).render(<>
        {tools.dataset.endpoint
            ? <ProfileEditor account={account} config={tools.dataset}/>
            : <GlassTooltip><GlassButton {...commentGlass} asChild aria-label="个人资料">
                <a href={profile.href} data-no-pjax=""><IdCard/></a>
            </GlassButton></GlassTooltip>}
        <GlassTooltip><GlassButton {...commentGlass} asChild aria-label="退出登录">
            <a href={logout.href} data-no-pjax=""><LogOut/></a>
        </GlassButton></GlassTooltip>
    </>)
}

function fillVisitor(form,values){
    const setter=Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set
    for(const name of Object.keys(guestFields)){
        const input=form.elements[name]
        if(!input)continue
        setter.call(input,values[name] || '')
        input.dispatchEvent(new Event('input',{bubbles:true}))
    }
}

function ProfileEditor({form,account,config,onApplied}){
    const modal=useRef(null)
    const [busy,setBusy]=useState(false)
    const [error,setError]=useState('')
    function show(){
        const inputs=modal.current.querySelector('form').elements
        inputs.author.value=form?form.elements.author.value:account.querySelector('strong').textContent
        inputs.url.value=form?form.elements.url.value:config.website
        if(form)inputs.email.value=form.elements.email.value
        setError('')
        modal.current.showModal()
        inputs.author.focus()
    }
    async function apply(e){
        e.preventDefault()
        e.stopPropagation()
        if(busy)return
        const data=Object.fromEntries(new FormData(e.currentTarget))
        data.author=data.author.trim()
        data.url=websiteAddress(data.url)
        if(!data.author)return setError('请填写昵称。')
        if(data.url && !/^https?:\/\/[^/]/i.test(data.url))return setError('请检查网址格式。')
        if(form){
            fillVisitor(form,data)
            onApplied(data.author)
        }else{
            setBusy(true)
            setError('')
            try{
                const response=await fetch(config.endpoint,{
                    method:'POST',mode:'same-origin',redirect:'error',
                    headers:{'Content-Type':'application/json','X-WP-Nonce':config.nonce},
                    body:JSON.stringify({name:data.author,nickname:data.author,url:data.url})
                })
                const user=await response.json()
                if(!response.ok || !user.name)return setError(user.message || '无法保存个人资料。')
                if(!modal.current)return
                account.querySelector('strong').textContent=user.name
                account.querySelector('.identity-face').firstChild.textContent=Array.from(user.name)[0]
                config.website=user.url || ''
            }catch{
                return setError('无法保存个人资料，请检查网络或重新登录。')
            }finally{setBusy(false)}
        }
        modal.current.close()
    }
    return <>
        <GlassTooltip><GlassButton {...commentGlass} type="button" aria-label="修改资料" aria-haspopup="dialog" onClick={show}><Pencil/></GlassButton></GlassTooltip>
        {createPortal(<dialog ref={modal} className="comment-dialog profile-dialog" aria-label="修改资料"
            onCancel={e=>{if(busy)e.preventDefault()}}>
            <form className="comment-sheet" onSubmit={apply}>
                <header><h2>修改资料</h2>
                    <div className="prism-ui"><GlassButton {...commentGlass} type="button" className="tool" aria-label="关闭" disabled={busy} onClick={()=>modal.current.close()}><X/></GlassButton></div>
                </header>
                {Object.entries(guestFields).map(([name,{label,type,maxLength,autoComplete}])=>
                    (form || name!=='email') && <label key={name}>{label}
                        <input name={name} type={type} maxLength={maxLength} autoComplete={autoComplete}
                            required={name==='author' || !!form?.elements[name]?.required} readOnly={busy}/>
                    </label>)}
                {error && <p role="alert">{error}</p>}
                <button type="submit" disabled={busy}>{busy?<LoadingRing/>:form?'确认':'保存修改'}</button>
            </form>
        </dialog>,document.body)}
    </>
}

export function VisitorIdentity({form,saved,compact=false}){
    const [name,setName]=useState('')
    useLayoutEffect(()=>{
        if(!saved || !form.elements.author || form.querySelector('.prism-field input:invalid'))return
        setName(form.elements.author.value.trim() || '朋友')
        form.setAttribute('data-known-visitor','')
        const reveal=event=>{
            if(event.target.closest('.prism-field')){form.removeAttribute('data-known-visitor');setName('')}
        }
        form.addEventListener('invalid',reveal,true)
        document.addEventListener('prism:forget-visitor',resetIdentity)
        return ()=>{
            form.removeEventListener('invalid',reveal,true)
            document.removeEventListener('prism:forget-visitor',resetIdentity)
        }
    },[form,saved])
    function resetIdentity(event){
        // Keep drafts in other cards. Clear only the previously filled profile.
        if(event.detail!==form && !form.hasAttribute('data-known-visitor'))return
        form.removeAttribute('data-known-visitor')
        fillVisitor(form,{})
        setName('')
    }
    function forget(){
        forgetCommenter(form)
        document.dispatchEvent(new CustomEvent('prism:forget-visitor',{detail:form}))
        form.elements.author.focus()
    }
    if(!name)return compact?null:<div className="visitor-welcome"><UserRound aria-hidden="true"/>你好，欢迎留言。</div>
    const display=name.includes('@')?'朋友':name
    return <div className="comment-identity is-visitor">
        <span className="identity-face" aria-hidden="true">{Array.from(display)[0]}</span>
        <div className="identity-info">
            <span>欢迎回来，<strong>{display}</strong></span>
            <span className="identity-badge prism-ui"><RoleLabel/></span>
        </div>
        <div className="identity-tools prism-ui">
            <ProfileEditor form={form} onApplied={setName}/>
            <GlassTooltip><GlassButton {...commentGlass} type="button" aria-label="清除本机保存的资料" onClick={forget}><UserRoundX/></GlassButton></GlassTooltip>
        </div>
    </div>
}

function commentCookies(form){
    const config=form.querySelector('[data-comment-cookies]') || form.closest('[data-comment-cookies]')
    return JSON.parse(config?.dataset.commentCookies || '{}')
}

export function savedCommenter({hash,field}){
    if(!field)return null
    try{
        const cookies=document.cookie.split(/;\s*/)
        function read(key){
            const prefix='comment_'+key+'_'+hash+'='
            const raw=cookies.find(value=>value.startsWith(prefix))?.slice(prefix.length) || ''
            return decodeURIComponent(raw.replace(/\+/g,' '))
        }
        const author=read('author'),email=read('author_email'),url=read('author_url').replaceAll('&#038;','&')
        if(author || email || url)return {author,email,url}
    }catch{}
    return null
}

function forgetCommenter(form){
    const {hash,path,domain}=commentCookies(form)
    for(const key of ['author','author_email','author_url']){
        document.cookie='comment_'+key+'_'+hash+'=; Max-Age=0; Path='+path+(domain?'; Domain='+domain:'')
    }
}

// Preserve the theme's sanitized icon when WordPress links become React controls.
export function categoryLabel(link){
    const icon=link.querySelector('.prism-category-icon')
    if(!icon)return <><Folder/><span>{link.textContent}</span></>
    return <><span aria-hidden="true" ref={node=>{if(node)node.replaceChildren(icon.cloneNode(true))}}/>{link.textContent}</>
}

export function enhanceContent(mount){
    enhanceShowcase()
    enhanceDiscovery(mount)
    for(const mark of document.querySelectorAll('.sticky-mark')){
        mount(mark).render(<GlassBadge>置顶</GlassBadge>)
    }

    const photo=document.querySelector('.has-banner-photo .page-banner')
    if(photo){
        const clear=()=>{
            photo.parentElement?.classList.remove('has-banner-photo')
            photo.remove()
        }
        if(photo.complete && !photo.naturalWidth)clear()
        else photo.addEventListener('error',clear,{once:true})
    }

    const form=document.getElementById('commentform')
    if(!form)return
    const website=createInputController()
    function completeWebsite(){
        const input=form.querySelector('#url')
        if(!input)return
        const value=websiteAddress(input.value)
        if(value!==input.value)website.setValue(value)
    }
    const visitor=form.querySelector('.visitor-identity')
    if(!visitor)return enhanceAccount(form,mount)
    const saved=savedCommenter(commentCookies(form))
    for(const input of form.querySelectorAll('input:is(#author,#email,#url)')){
        if(!['text','email','url'].includes(input.type))continue
        const previous=saved?.[input.id]
        const initial=typeof previous==='string'?previous:input.value
        const isWebsite=input.id==='url'
        const field=document.createElement('span')
        field.className='prism-field prism-ui'
        input.replaceWith(field)
        mount(field).render(<Field name={input.name}>
            <GuestInput size="lg" defaultValue={isWebsite?websiteAddress(initial):initial}
                id={input.id} name={input.name} type={isWebsite?'url':input.type} required={input.required}
                {...(isWebsite && {controller:website,pattern:'[Hh][Tt][Tt][Pp][Ss]?://.+',
                    onBlurCapture:completeWebsite,onKeyDown:e=>{if(e.key==='Enter'&&!e.nativeEvent.isComposing)completeWebsite()}})}
                autoComplete={input.autocomplete} maxLength={input.maxLength>0?input.maxLength:undefined}
                aria-describedby={input.getAttribute('aria-describedby')} placeholder={input.placeholder}/>
            {input.required && <GlassInputError className="field-hint" match="valueMissing">
                {input.id==='author'?'请填写昵称':'请填写邮箱'}
            </GlassInputError>}
            {isWebsite && <GlassInputError className="field-hint">请填写网站域名或完整网址</GlassInputError>}
            {input.type==='email' && <GlassInputError className="field-hint" match="typeMismatch">请检查邮箱格式</GlassInputError>}
        </Field>)
    }
    const profile=mount(visitor)
    profile.render(<VisitorIdentity form={form} saved={saved}/>)
    form.addEventListener('prism:posted',()=>{
        profile.render(<VisitorIdentity form={form} saved={savedCommenter(commentCookies(form))}/>)
    })
    return completeWebsite
}

// Decorate text links only. Keep the original href, target and click behavior.
export function articleLinks(){
    const body=document.querySelector('.single-post .article-body > .prose')
    if(!body)return
    const destinations=new Map()
    for(const link of body.querySelectorAll('a[href]')){
        if(!link.textContent.trim() || link.closest('pre,code,.wp-block-file,.wp-block-button,[data-no-link-preview],[data-no-tooltip]') ||
            link.matches('[download],[role=button],.wp-element-button,.wp-block-button__link') ||
            link.querySelector('img,svg,video,picture,canvas,code'))continue
        let url
        try{url=new URL(link.href)}catch{continue}
        const host=url.hostname.replace(/\.$/,'')
        if(!/^https?:$/.test(url.protocol) || url.username || url.password || url.port ||
            host.replace(/^www\./,'')===location.hostname.replace(/^www\./,'') ||
            !host.includes('.') || /\.(?:\d+|local|localhost|test|internal|invalid|onion|lan|home|example)$/.test(host))continue
        link.classList.add('article-outbound')
        const icon=new Image(16,16)
        icon.alt=''
        icon.dataset.noZoom=''
        icon.loading='lazy'
        icon.decoding='async'
        icon.referrerPolicy='no-referrer'
        icon.addEventListener('error',()=>icon.remove(),{once:true})
        icon.src='https://favicon.la/'+encodeURIComponent(host)
        link.prepend(icon)
        url.search=url.hash=''
        destinations.set(link,url)
    }
    if(!destinations.size)return
    const life=new AbortController()
    const opts={signal:life.signal}
    const preview=document.createElement('div')
    preview.className='article-preview'
    preview.hidden=true
    preview.setAttribute('aria-hidden','true')
    preview.innerHTML='<div></div><strong></strong><span></span>'
    const [media,title,domain]=preview.children
    document.body.append(preview)
    let active,timer,expiry
    function close(){
        clearTimeout(timer)
        clearTimeout(expiry)
        preview.hidden=true
        active=null
    }
    function place(){
        if(!active)return
        const box=active.getBoundingClientRect()
        if(!active.isConnected || box.bottom<0 || box.top>innerHeight)return close()
        const w=preview.offsetWidth,h=preview.offsetHeight
        const x=Math.min(innerWidth-w-12,box.left+(box.width-w)/2)
        const above=box.top-h-10
        const y=above>=12?above:Math.min(innerHeight-h-12,box.bottom+10)
        preview.style.left=Math.max(12,x)+'px'
        preview.style.top=Math.max(12,y)+'px'
    }
    function show(link){
        if(!link.isConnected)return
        const url=destinations.get(link)
        active=link
        title.textContent=link.textContent.trim()
        domain.textContent=url.hostname
        const image=new Image()
        image.alt=''
        image.decoding='async'
        image.referrerPolicy='no-referrer'
        media.hidden=false
        image.hidden=true
        media.replaceChildren(image)
        preview.hidden=false
        place()
        function finish(ok){
            if(active!==link || image!==media.firstChild)return
            clearTimeout(expiry)
            media.hidden=!ok
            image.hidden=!ok
            place()
        }
        image.onload=()=>finish(image.naturalWidth>=240 && image.naturalHeight>=120)
        image.onerror=()=>finish(false)
        expiry=setTimeout(()=>finish(false),7500)
        image.src='https://image.thum.io/get/width/640/crop/400/noanimate/'+url.href
    }
    function enter(event){
        const link=event.target.closest('a')
        if(!destinations.has(link) || link.contains(event.relatedTarget))return
        if(event.type==='pointerover'?event.pointerType!=='mouse':!link.matches(':focus-visible'))return
        close()
        timer=setTimeout(()=>show(link),230)
    }
    function leave(event){
        const link=event.target.closest('a')
        if(destinations.has(link) && !link.contains(event.relatedTarget))close()
    }
    body.addEventListener('pointerover',enter,opts)
    body.addEventListener('pointerout',leave,opts)
    body.addEventListener('focusin',enter,opts)
    body.addEventListener('focusout',leave,opts)
    body.addEventListener('click',close,opts)
    window.addEventListener('scroll',place,{...opts,passive:true})
    window.addEventListener('resize',place,opts)
    document.addEventListener('keydown',e=>{if(e.key==='Escape')close()},opts)
    return ()=>{close();life.abort();preview.remove()}
}
