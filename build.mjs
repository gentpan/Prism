import {build} from 'esbuild'
import {execFileSync} from 'node:child_process'
import {writeFileSync,readFileSync,copyFileSync,mkdirSync} from 'node:fs'
import postcss from 'postcss'

await build({entryPoints:['src/prism.jsx'],bundle:true,jsx:'automatic',minify:true,
  define:{'process.env.NODE_ENV':'"production"'},outfile:'assets/js/prism.js',legalComments:'linked'})
await build({entryPoints:['src/editor-weather.js'],bundle:true,outfile:'assets/js/note-weather.js'})
// Keep utility classes away from Gutenberg, plugin output and the admin bar.
const css = postcss.parse(execFileSync('node_modules/.bin/tailwindcss',['-i','src/ui.css','--minify'],{encoding:'utf8'}))
css.walkAtRules('layer', layer=>{
  if(layer.params!=='utilities') return
  layer.walkRules(rule=>{
    if(rule.parent.type==='rule' || rule.selector.includes('&')) return
    rule.selectors=rule.selectors.map(selector=>':where(.prism-ui,[data-glass-popup]) '+selector)
  })
})
writeFileSync('assets/css/glass.css',css.toString())

// Only the fonts used by configured footer icons will be fetched by the browser.
const fa='node_modules/@fortawesome/fontawesome-free/'
const icons={}
for(const [name,meta] of Object.entries(JSON.parse(readFileSync(fa+'metadata/icon-families.json','utf8')))){
  const styles=meta.familyStylesByLicense.free.filter(s=>s.family==='classic').map(s=>s.style)
  if(!styles.length)continue
  for(const key of [name,...(meta.aliases?.names||[])]) icons[key]=[meta.unicode,...styles]
}
mkdirSync('assets/fonts',{recursive:true})
writeFileSync('assets/fonts/icons.json',JSON.stringify(icons))
for(const font of ['fa-brands-400','fa-regular-400','fa-solid-900']){
  copyFileSync(fa+'webfonts/'+font+'.woff2','assets/fonts/'+font+'.woff2')
}
copyFileSync(fa+'LICENSE.txt','assets/licenses/font-awesome.txt')
