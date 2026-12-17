import axios from 'axios'
import Ls from '@/scripts/services/ls.js'

window.Ls = Ls

const instance = axios.create({
  withCredentials: true,
  headers: {
    common: {
      'X-Requested-With': 'XMLHttpRequest',
    },
  },
})

instance.interceptors.request.use(function (config) {
  const companyId = Ls.get('selectedCompany')
  const authToken = Ls.get('auth.token')

  if (authToken) {
    config.headers.Authorization = authToken
  }

  if (companyId) {
    config.headers.company = companyId
  }

  // Mutating installation endpoints require the one-time setup token the
  // operator reads from storage/app/installation-token on the server.
  if (config.url && config.url.includes('/installation/')) {
    const installationToken = Ls.get('installation.token')

    if (installationToken) {
      config.headers['X-Installation-Token'] = installationToken
    }
  }

  return config
})

function http(config) {
  return instance(config)
}

http.get = instance.get.bind(instance)
http.post = instance.post.bind(instance)
http.put = instance.put.bind(instance)
http.delete = instance.delete.bind(instance)
http.patch = instance.patch.bind(instance)

export default http
