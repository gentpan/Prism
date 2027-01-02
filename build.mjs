import {build} from 'esbuild'
import {execFileSync} from 'node:child_process'
import {writeFileSync,readFileSync,copyFileSync,mkdirSync,readdirSync} from 'node:fs'
import postcss from 'postcss'

const front=await build({metafile:true,entryPoints:['src/prism.jsx'],bundle:true,jsx:'automatic',minify:true,supported:{'template-literal':false},
  define:{'process.env.NODE_ENV':'"production"'},outfile:'assets/js/prism.js',legalComments:'linked'})
await build({entryPoints:['src/login.js','src/passkeys.js','assets/css/login.css'],outdir:'assets',entryNames:'[name].min',minify:true,bundle:true})
const weather=await build({metafile:true,entryPoints:['src/editor-weather.js'],bundle:true,write:false})
// Tailwind scans the whole glass directory, including files outside the JS bundles.
const inputs = new Set([front,weather].flatMap(result => Object.keys(result.metafile.inputs)))
for (const name of readdirSync('src/glass')) {
  if (/\.[jt]sx?$/.test(name) && !inputs.has('src/glass/' + name)) {
    console.warn('Unreferenced glass module: src/glass/' + name)
  }
}

// Keep utility classes away from Gutenberg, plugin output and the admin bar.
const css = postcss.parse(execFileSync('node_modules/.bin/tailwindcss',['-i','src/ui.css','--minify'],{encoding:'utf8'}))
css.walkAtRules('layer', layer=>{
  if(layer.params!=='utilities') return
  layer.walkRules(rule=>{
    if(rule.parent.type==='rule' || rule.selector.includes('&')) return
    rule.selectors=rule.selectors.map(selector=>':where(.prism-ui) '+selector)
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

// Each editor supplies its own configuration via WordPress before this bundle.
const admin = ['submit','icon-picker','social','banner','logo','login-background','bulk-webp','page-banner','note-weather']
const guard = {
  social: "document.getElementById('prism-social-list')",
  'page-banner': "typeof prismPageBanner !== 'undefined'",
  'note-weather': "typeof prismWeather !== 'undefined'"
}
const code = admin.map(name => {
  const js = name === 'note-weather' ? weather.outputFiles[0].text : readFileSync('assets/js/' + name + '.js','utf8')
  return guard[name] ? 'if (' + guard[name] + ') {\n' + js + '\n}' : js
}).join('\n;\n')
await build({stdin:{contents:code},format:'iife',minify:true,outfile:'assets/admin.min.js'})
execFileSync(process.execPath,['scripts/styles.mjs'])
