import hljs from 'highlight.js/lib/core'
import bash from 'highlight.js/lib/languages/bash'
import css from 'highlight.js/lib/languages/css'
import diff from 'highlight.js/lib/languages/diff'
import dockerfile from 'highlight.js/lib/languages/dockerfile'
import dos from 'highlight.js/lib/languages/dos'
import go from 'highlight.js/lib/languages/go'
import ini from 'highlight.js/lib/languages/ini'
import javascript from 'highlight.js/lib/languages/javascript'
import json from 'highlight.js/lib/languages/json'
import markdown from 'highlight.js/lib/languages/markdown'
import nginx from 'highlight.js/lib/languages/nginx'
import php from 'highlight.js/lib/languages/php'
import python from 'highlight.js/lib/languages/python'
import sql from 'highlight.js/lib/languages/sql'
import typescript from 'highlight.js/lib/languages/typescript'
import xml from 'highlight.js/lib/languages/xml'
import yaml from 'highlight.js/lib/languages/yaml'
import {useState,useEffect} from 'react'
import {Check,Copy,ChevronDown,CodeXml,WrapText} from 'lucide-react'
import {toast} from './toast'
import {arrangeArticlePhotos} from './article-photos'

// Highlight external commands at command boundaries, without colouring their arguments.
function shellGrammar(hl){
    const grammar=bash(hl)
    grammar.contains.unshift({
        begin:[/(?:^|&&|\|\|?|;)\s*/,/(?:apt(?:-get)?|bash|cat|chmod|chown|cp|curl|docker|git|magick|mkdir|mv|nano|npm|php|python3?|ss|sudo|systemctl|tar|wget|xray|acme\.sh)(?=\s|$)/],
        beginScope:{2:'built_in'},relevance:0
    })
    return grammar
}
const grammars={bash:shellGrammar,css,diff,dockerfile,dos,go,ini,javascript,json,markdown,nginx,php,python,sql,typescript,xml,yaml}
let registered=false
function highlight(pre,code,source){
    const marker=[...code.classList,...pre.classList].find(c=>/^(lang|language)-/.test(c))
    const hint=(code.dataset.language || pre.dataset.language || marker?.replace(/^lang(uage)?-/,'') || '').trim().toLowerCase()
    const lang=hint==='generic'?'':hint
    if(source.length>50000 || !source.trim())return lang
    if(source.trim().split(/\s+/).every(part=>/^[a-z][\w+.-]*:\/\/.+/i.test(part)))return 'URL'
    if(!registered){
        for(const [name,grammar] of Object.entries(grammars))hljs.registerLanguage(name,grammar)
        registered=true
    }
    if(lang && !hljs.getLanguage(lang))return lang
    if(!lang && source.length>12000)return ''
    let syntax=lang
    if(!syntax){
        if(/^\s*<[a-z!?]/i.test(source))syntax='xml'
        else if(/^\s*@echo\s+off\b/i.test(source))syntax='dos'
        else if(/^\s*(?:cd\s+\/|git clone\s|magick -|#!.*\/bash\b)/.test(source))syntax='bash'
    }
    const result=syntax?hljs.highlight(source,{language:syntax}):hljs.highlightAuto(source)
    if(result.language && (syntax || result.relevance>=2)){
        code.innerHTML=result.value
        if(syntax==='html')return 'HTML'
        if(hljs.getLanguage(result.language)===hljs.getLanguage('dos'))return 'Batch'
        return hljs.getLanguage(result.language)?.name || result.language
    }
    return ''
}

function CopyText({source,label}){
    const [copied,setCopied]=useState(false)
    useEffect(()=>{
        if(!copied)return
        const timer=setTimeout(()=>setCopied(false),2000)
        return ()=>clearTimeout(timer)
    },[copied])
    async function copy(){
        try{await navigator.clipboard.writeText(source);setCopied(true)}
        catch{toast.error('复制失败，请手动选择文字。')}
    }
    const status=copied?'已复制':label
    return <button type="button" aria-label={status} title={status} onClick={copy} data-copied={copied || undefined}>
        {copied?<Check aria-hidden="true"/>:<Copy aria-hidden="true"/>}
        <span aria-live="polite">{copied?'已复制':'复制'}</span>
    </button>
}

function CodeTools({source,language,panel}){
    const [expanded,setExpanded]=useState(false)
    const [wrapped,setWrapped]=useState(panel.classList.contains('is-wrapped'))
    const long=source.trimEnd().split(/\n/).length>20
    return <>
        <span><CodeXml aria-hidden="true"/>{language || '代码'}</span>
        {long && <button type="button" aria-expanded={expanded} onClick={()=>{
            panel.classList.toggle('is-expanded',!expanded)
            setExpanded(!expanded)
        }}>{expanded?'收起':'展开全部'}<ChevronDown/></button>}
        <button type="button" aria-pressed={wrapped} aria-label="自动换行" title="自动换行" onClick={()=>{
            panel.classList.toggle('is-wrapped',!wrapped)
            setWrapped(!wrapped)
        }}><WrapText/></button>
        <CopyText source={source} label="复制代码"/>
    </>
}

export function enhanceArticle(mount){
    const body=document.querySelector('.single-post .article-body > .prose')
    if(!body)return
    // Capture rendered paragraphs and line breaks before adding controls or code labels.
    for(const quote of body.querySelectorAll('blockquote:not(blockquote blockquote)')){
        const source=quote.innerText.trim()
        if(!source)continue
        const tools=document.createElement('span')
        tools.className='quote-copy'
        quote.append(tools)
        mount(tools).render(<CopyText source={source} label="复制引用"/>)
    }
    arrangeArticlePhotos(body)
    // Scroll wide tables locally, keeping native table semantics and headers.
    for(const table of body.querySelectorAll('table')){
        if(table.parentElement.closest('.wp-block-table,.article-table,td,th,pre'))continue
        const region=document.createElement('div')
        region.className='article-table'
        region.tabIndex=0
        region.setAttribute('role','region')
        region.setAttribute('aria-label',table.caption?.textContent.trim() || '表格')
        table.before(region)
        region.append(table)
    }
    // The classic editor also puts a heading and its paragraph on either side of a <br>.
    for(const p of body.querySelectorAll(':scope > p')){
        const bold=p.firstElementChild
        if(!bold?.matches('strong,b') || bold.children.length)continue
        const title=bold.textContent.trim()
        if(!/^.{2,32}$/u.test(title) || /[。！？；：.!?:;]$/.test(title))continue
        if(p.childElementCount===1 && p.textContent.trim()===title)p.classList.add('article-subhead')
        else if(bold.nextElementSibling?.matches('br')){
            if(!bold.previousSibling?.textContent.trim() && !bold.nextSibling?.textContent.trim())bold.classList.add('article-subhead')
        }
    }
    const enhance=pre=>{
        const code=pre.querySelector(':scope > code:only-child') || pre
        if(code.children.length && [...code.children].some(n=>n.tagName!=='BR'))return
        const source=code.innerHTML.includes('<br')?code.innerText:code.textContent
        if(!source.trim())return
        let language=''
        try{language=highlight(pre,code,source)}catch{/* Keep the original text readable. */}
        const panel=document.createElement('div')
        panel.className='article-code'
        if(language==='HTML' || language==='URL' || matchMedia('(max-width:650px)').matches)panel.classList.add('is-wrapped')
        const tools=document.createElement('div')
        tools.className='article-code-tools'
        pre.before(panel)
        panel.append(tools,pre)
        if(!pre.hasAttribute('tabindex'))pre.tabIndex=0
        mount(tools).render(<CodeTools {...{source,language,panel}}/>)
    }
    const observer=window.IntersectionObserver && new IntersectionObserver(entries=>{
        for(const {target,isIntersecting} of entries){
            if(!isIntersecting || !target.isConnected)continue
            observer.unobserve(target)
            enhance(target)
        }
    },{rootMargin:'500px'})
    for(const pre of body.querySelectorAll('pre')){
        const skip='.wp-block-verse,.wp-block-preformatted,.hljs,.nohighlight,.no-highlight,[data-no-highlight],[data-highlighted],.article-code'
        if(pre.closest(skip) || pre.querySelector(skip))continue
        if(observer)observer.observe(pre)
        else enhance(pre)
    }
    return ()=>observer?.disconnect()
}
