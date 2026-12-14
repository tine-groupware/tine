// docs see https://bootstrap-vue.org/docs/components/alert
import { createBootstrap } from "bootstrap-vue-next";

Ext.form.VueAlert = Ext.extend(Ext.BoxComponent, {
    vueHandle: null,
    label: '',
    variant: 'primary',
    props: null,

    autoHeight: true,

    afterRender: async function() {
        this.supr().afterRender.call(this, arguments)

        const {createApp, h, reactive} = window.vue
        const {default: VueAlert} = await import(/* webpackChunkName: "Tinebase/js/VueAlert"*/'./VueAlert.vue')
        // destroyed while the component was loaded (e.g. a dialog closed right away): nothing to mount into
        if (this.isDestroyed) {
            return
        }
        this.props = reactive({
            label: this.label,
            variant: this.variant
        })
        this.vueHandle = createApp({
            render: () => h(VueAlert, this.props)
        });
        this.vueHandle.use(createBootstrap())
        this.vueHandle.mount('#'+this.el.id)
    },

    beforeDestroy: function() {
        // not mounted yet: the component is still loaded (afterRender)
        this.vueHandle?.unmount()
        this.vueHandle = null
    },

    setText: function(t){
        // in case the props or vueHandle is not initialized
        if(!this.props || !this.vueHandle) {
            this.label = t
            return
        }
        this.props.label = t
    },

    onShow: function() {
        this.supr().onShow.call(this, arguments)
        this.getVisibilityEl().setStyle('display', 'initial')
    }
})

Ext.reg('v-alert', Ext.form.VueAlert)