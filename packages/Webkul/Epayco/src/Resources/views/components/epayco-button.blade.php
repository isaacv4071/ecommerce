@pushOnce('scripts')
    <script type="text/x-template" id="v-epayco-button-template">
        <button
            class="primary-button w-max rounded-2xl bg-yellow-500 px-11 py-3 max-md:mb-4 max-md:w-full max-md:max-w-full max-md:rounded-lg max-sm:py-1.5"
            @click="payWithEpayco"
        >
            Pagar con ePayco
        </button>
    </script>

    <script type="module">
        app.component('v-epayco-button', {
            template: '#v-epayco-button-template',

            data() {
                return {
                    checkoutConfig: null,
                    publicKey: "{{ core()->getConfigData('sales.payment_methods.epayco.public_key') }}",
                    testMode: "{{ core()->getConfigData('sales.payment_methods.epayco.test_mode') == 1 ? 'true' : 'false' }}",
                };
            },

            mounted() {
                this.loadEpaycoScript();
                this.fetchCheckoutConfig();
            },

            methods: {
                loadEpaycoScript() {
                    if (!window.ePayco) {
                        const script = document.createElement("script");
                        script.src = "https://checkout.epayco.co/checkout.js";
                        script.async = true;
                        script.onload = () => console.log("Librería de ePayco cargada");
                        document.head.appendChild(script);
                    }
                },
                fetchCheckoutConfig() {
                    axios.get("{{ route('epayco.checkout.config') }}")
                        .then(response => {
                            this.checkoutConfig = response.data;
                        })
                        .catch(error => {
                            console.error("Error consultando la configuración de ePayco", error);
                        });
                },
                payWithEpayco() {
                    if (!this.checkoutConfig) {
                        alert("La configuración de ePayco aún no ha sido cargada.");
                        return;
                    }

                    const handler = ePayco.checkout.configure({
                        key: this.publicKey,
                        test: this.testMode,
                    });

                    // Genera un invoice único combinando el prefijo del backend y un número aleatorio
                    const invoice = `${this.checkoutConfig.invoice_prefix}${Math.floor(Math.random() * 100000)}`;

                    handler.open({
                        external: this.checkoutConfig.external,
                        amount: this.checkoutConfig.amount,
                        currency: this.checkoutConfig.currency,
                        name: this.checkoutConfig.name,
                        description: this.checkoutConfig.description,
                        invoice: invoice,
                        response: this.checkoutConfig.response,
                        confirmation: this.checkoutConfig.confirmation,
                        country: this.checkoutConfig.country,
                        lang: this.checkoutConfig.lang,
                        tax_base: this.checkoutConfig.tax_base,
                        tax: this.checkoutConfig.tax,
                        tax_ico: this.checkoutConfig.tax_ico,
                    });
                }
            }
        });
    </script>
@endPushOnce