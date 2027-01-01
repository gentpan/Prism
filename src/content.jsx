import {enhanceDiscovery} from './discovery'
import {enhanceShowcase} from './showcase'
import {Field} from '@ui-sdk/react/field'
import {createInputController} from '@ui-sdk/react/input'
import {Folder,UserRound,Mail,Globe,Pencil,ChevronUp,UserRoundX,IdCard,LogOut,ShieldCheck,BadgeCheck} from 'lucide-react'
import {useLayoutEffect,useState} from 'react'
import {GlassButton} from './glass/glass-button'
import {commentGlass} from './optics'
import {GlassTooltip} from './glass/glass-tooltip'
import {GlassLayer} from './glass/glass-layer'
import {GlassInput,GlassInputError} from './glass/glass-input'
import {GlassBadge} from './glass/glass-badge'

const visitorKey='prism-commenter'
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
        {admin?<ShieldCheck/>:member?<BadgeCheck/>:null}
        {admin?'管理员':member?'已登录':'访客'}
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
    const controls=[...tools.querySelectorAll('a')].map((a,i)=>({href:a.href,label:a.getAttribute('aria-label'),Icon:i?LogOut:IdCard}))
    mount(tools).render(<>{controls.map(({href,label,Icon})=>
        <GlassTooltip key={label}>
            <GlassButton {...commentGlass} asChild aria-label={label}>
                <a href={href} data-no-pjax=""><Icon/></a>
            </GlassButton>
        </GlassTooltip>)}</>)
}

function VisitorIdentity({form}){
    const [name,setName]=useState('')
    const [open,setOpen]=useState(true)
    function toggle(expand){
        if(!expand){
            const invalid=form.querySelector('.prism-field input:invalid')
            if(invalid){invalid.reportValidity();return}
            setName(form.elements.author.value.trim())
        }
        setOpen(expand)
        form.toggleAttribute('data-known-visitor',!expand)
    }
    useLayoutEffect(()=>{
        const {author,email}=form.elements
        if(!author?.value.trim() || !email?.value.trim() || form.querySelector('.prism-field input:invalid'))return
        toggle(false)
        const reveal=event=>{
            if(event.target.closest('.prism-field'))toggle(true)
        }
        form.addEventListener('invalid',reveal,true)
        return ()=>form.removeEventListener('invalid',reveal,true)
    },[form])
    function forget(){
        clearLegacyCommenter()
        const {hash,path,domain}=commentCookies()
        for(const key of ['author','author_email','author_url']){
            document.cookie='comment_'+key+'_'+hash+'=; Max-Age=0; Path='+path+(domain?'; Domain='+domain:'')
        }
        const consent=form.elements['wp-comment-cookies-consent']
        if(consent)consent.checked=false
        for(const id of ['author','email','url']){
            const input=form.elements[id]
            if(!input)continue
            const setter=Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set
            setter.call(input,'')
            input.dispatchEvent(new Event('input',{bubbles:true}))
        }
        setName('')
        form.elements.author.focus()
    }
    if(!name)return <div className="visitor-welcome"><UserRound aria-hidden="true"/>你好，欢迎留言。</div>
    const display=name.includes('@')?'朋友':name
    return <div className="comment-identity is-visitor">
        <span className="identity-face" aria-hidden="true">{Array.from(display)[0]}</span>
        <div className="identity-info">
            <span>欢迎回来，<strong>{display}</strong></span>
            <span className="identity-badge prism-ui"><RoleLabel/></span>
        </div>
        <div className="identity-tools prism-ui">
            {open && <GlassTooltip><GlassButton {...commentGlass} type="button" aria-label="清除本机保存的资料" onClick={forget}><UserRoundX/></GlassButton></GlassTooltip>}
            <GlassTooltip><GlassButton {...commentGlass} type="button" aria-expanded={open} aria-label={open?'收起资料':'修改资料'}
                onClick={()=>toggle(!open)}>
                {open?<ChevronUp/>:<Pencil/>}
            </GlassButton></GlassTooltip>
        </div>
    </div>
}

export function commentCookies(){
    return JSON.parse(document.querySelector('[data-comment-cookies]')?.dataset.commentCookies || '{}')
}

export function savedCommenter(){
    const {hash,enabled}=commentCookies()
    if(!enabled)return null
    try{
        const cookies=document.cookie.split(/;\s*/)
        function read(key){
            const prefix='comment_'+key+'_'+hash+'='
            const raw=cookies.find(value=>value.startsWith(prefix))?.slice(prefix.length) || ''
            return decodeURIComponent(raw.replace(/\+/g,' '))
        }
        const email=read('author_email')
        if(email)return {author:read('author'),email,url:read('author_url').replaceAll('&#038;','&'),consent:true}
        // Older releases used localStorage. Retire it on the next successful submission.
        const old=JSON.parse(localStorage.getItem(visitorKey))
        if(old && ['author','email','url'].every(key=>typeof old[key]==='string'))return {...old,consent:false}
    }catch{}
    return null
}

export function clearLegacyCommenter(){
    try{localStorage.removeItem(visitorKey)}catch{}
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
    const saved=savedCommenter()
    const consent=form.elements['wp-comment-cookies-consent']
    if(consent && saved?.consent)consent.checked=true
    const icons={author:UserRound,email:Mail,url:Globe}
    for(const input of form.querySelectorAll('input:is(#author,#email,#url)')){
        if(!['text','email','url'].includes(input.type))continue
        const Icon=icons[input.id]
        const previous=saved?.[input.id]
        const initial=typeof previous==='string'?previous:input.value
        const isWebsite=input.id==='url'
        const field=document.createElement('span')
        field.className='prism-field prism-ui'
        input.replaceWith(field)
        mount(field).render(<Field name={input.name}>
            <GlassInput size="lg" clearable="inside" clearLabel={{author:'清空昵称',email:'清空邮箱',url:'清空网址'}[input.id]}
                defaultValue={isWebsite?websiteAddress(initial):initial} start={<Icon className="field-icon" aria-hidden="true" strokeWidth={1.75}/>}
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
    mount(visitor).render(<VisitorIdentity form={form}/>)
    return completeWebsite
}
