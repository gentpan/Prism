/* global wp, prismPageBanner */
;(() => {
    const config = prismPageBanner
    const {createElement:h, useState, useEffect} = wp.element
    const key = '_prism_page_banner'
    const isUrl = value => /^https?:\/\/[^/\s]+/i.test(value)
    const options = Object.entries(config.labels).map(([id,label]) => h('option',{key:id,value:id},label))

    function Background({value,template,onChange}) {
        const [images,setImages] = useState({[config.value]:config.src})
        const [failed,setFailed] = useState('')
        const [url,setUrl] = useState(isUrl(value) ? value : '')
        const custom = isUrl(value) || value.startsWith('media:')
        const preset = value || config.defaults[template]
        const src = custom ? (isUrl(value) ? value : images[value]) : config.images[preset]
        const auto = config.labels[config.defaults[template]]
        useEffect(() => {
            setUrl(isUrl(value) ? value : '')
            if (!value.startsWith('media:') || images[value]) return
            const attachment = wp.media.attachment(Number(value.slice(6)))
            attachment.fetch().then(() => setImages(old=>({...old,[value]:attachment.get('url')})))
        },[value])
        function pick() {
            const picker = wp.media({title:'选择页头背景',button:{text:'使用这张图片'},library:{type:'image'},multiple:false})
            picker.on('select',()=>{
                const file=picker.state().get('selection').first().toJSON()
                const id='media:'+file.id
                setImages(old=>({...old,[id]:file.url}))
                setFailed('')
                onChange(id)
            })
            picker.open()
        }
        return h('div',{className:'prism-editor-fields'},
            h('label',null,'背景样式',
                h('select',{value:custom?'custom':value,onChange:e=>{setUrl('');onChange(e.target.value)}},
                    h('option',{value:''},auto?'跟随模板 · '+auto:'跟随模板 · 原始标题'),
                    ...options,
                    custom && h('option',{value:'custom'},'自定义图片')
                )
            ),
            preset && h('div',{className:'prism-page-banner-preview'},
                src && failed!==src && h('img',{src,alt:'页头背景预览',referrerPolicy:'no-referrer',onError:()=>setFailed(src)})
            ),
            src && failed===src && h('span',{role:'status'},'无法预览图片，请检查地址。'),
            h('div',{className:'prism-editor-actions'},
                h('button',{type:'button',className:'button',onClick:pick},custom?'更换图片':'上传或选择图片'),
                custom && h('button',{type:'button',className:'button',onClick:()=>onChange('')},'恢复默认')
            ),
            h('label',null,'图片网址',
                h('input',{type:'url',value:url,placeholder:'https://',onChange:e=>{
                    const next=e.target.value.trim()
                    setUrl(next)
                    if (isUrl(next) || !next) onChange(next)
                }})
            ),
            url && !isUrl(url) && h('span',{role:'status'},'请填写以 https:// 或 http:// 开头的完整网址。'),
            h('p',null,'推荐 1800 × 276 px。手机端居中裁切，请把主体放在中间。'),
            h('p',null,'新上传的 JPG 和静态 PNG 自动转为 WebP。填写网址或选择已有图片时保留原图。')
        )
    }

    function BlockPanel(){
        const {value,template} = wp.data.useSelect(select=>{
            const editor=select('core/editor')
            return {value:editor.getEditedPostAttribute('meta')?.[key] || '',template:editor.getEditedPostAttribute('template')}
        },[])
        return h(wp.editor.PluginDocumentSettingPanel,{name:'background',title:'页头背景'},
            h(Background,{value,template,onChange:next=>wp.data.dispatch('core/editor').editPost({meta:{[key]:next}})})
        )
    }
    function ClassicPanel(){
        const selector=document.querySelector('#page_template')
        const [template,setTemplate]=useState(selector?.value)
        const [value,setValue]=useState(config.value)
        useEffect(()=>{
            const update=()=>setTemplate(selector.value)
            selector?.addEventListener('change',update)
            return ()=>selector?.removeEventListener('change',update)
        },[])
        return h(wp.element.Fragment,null,
            h('input',{type:'hidden',name:'prism_page_banner',value}),
            h(Background,{value,template,onChange:setValue})
        )
    }
    if(config.block)wp.plugins.registerPlugin('prism-page-banner',{render:BlockPanel})
    else wp.domReady(()=>{
        const node=document.getElementById('prism-banner-editor')
        if(node)wp.element.createRoot(node).render(h(ClassicPanel))
    })
})()
