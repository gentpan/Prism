function watchFriendImage(img){
    function failed(){
        const fallback=img.dataset.fallback
        if(!fallback)return img.remove()
        delete img.dataset.fallback
        img.classList.add('friend-icon')
        img.src=fallback
    }
    img.addEventListener('error',failed)
    if(img.complete && !img.naturalWidth)failed()
}

// Enhance the existing blocks in place. Original links, media and text still work without JS.
export function enhanceShowcase(){
    for(const img of document.querySelectorAll('.foot-friend-avatar img')){
        watchFriendImage(img)
    }
    const body=document.querySelector('[data-showcase]')
    if(!body)return
    const friends=body.dataset.showcase==='friends'
    if(friends){
        for(const item of body.querySelectorAll(':scope > ul > li')){
            const link=item.querySelector('a[href]')
            if(!link)continue
            let image=item.querySelector('img:not(.emoji)')
            const badge=document.createElement('span')
            badge.className='friend-avatar'
            badge.setAttribute('aria-hidden','true')
            const initial=Array.from(link.textContent.trim())[0] || '↗'
            badge.textContent=initial
            const {avatar,favicon}=link.dataset
            if(!image && (avatar || favicon)){
                image=new Image(46,46)
                image.alt=''
                image.loading='lazy'
                image.referrerPolicy='no-referrer'
                if(avatar && favicon)image.dataset.fallback=favicon
                if(!avatar)image.className='friend-icon'
                image.src=avatar || favicon
            }
            if(image){
                badge.append(image)
                watchFriendImage(image)
            }
            item.prepend(badge)
            link.classList.add('friend-name')
        }
    }
    const groups=[]
    let group
    for(const el of body.children){
        if(el.matches('h2')){
            group={title:el.textContent.trim(),nodes:[el],heading:el,count:0}
            groups.push(group)
        }else if(group){
            group.nodes.push(el)
            if(friends && el.matches('ul'))group.count+=el.querySelectorAll(':scope > li').length
            if(!friends && el.matches('.wp-block-media-text'))group.count++
        }
    }
    for(const {heading,count} of groups){
        if(!count)continue
        const total=document.createElement('small')
        total.textContent=count+(friends?' 个站点':' 件')
        heading.append(total)
    }
    if(friends || groups.length<2 || groups.some(g=>!g.count || !g.title))return
    // Only collapse section headings for a pure card grid. Keep any intervening
    // paragraphs, galleries, and other author blocks in their original context.
    if(groups.some(g=>g.nodes.length!==g.count+1) || body.querySelector('.wp-block-media-text')!==groups[0].nodes[1])return
    for(const group of groups){
        group.heading.hidden=true
        for(const card of group.nodes.slice(1)){
            const category=document.createElement('span')
            category.className='item-category'
            category.textContent=group.title
            card.querySelector('.wp-block-media-text__content')?.prepend(category)
        }
    }
    groupFilter(groups.map(g=>({title:g.title,nodes:g.nodes.slice(1)})),groups[0].heading,'按分类筛选')
}

export function groupFilter(groups,before,label){
    const controls=document.createElement('div')
    controls.className='showcase-filter'
    controls.setAttribute('role','group')
    controls.setAttribute('aria-label',label)
    const buttons=[null,...groups].map(option=>{
        const button=document.createElement('button')
        button.type='button'
        button.textContent=option?.title || '全部'
        button.setAttribute('aria-pressed',String(!option))
        button.onclick=()=>{
            for(const item of buttons)item.setAttribute('aria-pressed',String(item===button))
            for(const g of groups){
                for(const el of g.nodes)el.hidden=!!option && g!==option
            }
        }
        controls.append(button)
        return button
    })
    before.before(controls)
}
